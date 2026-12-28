<?php

declare(strict_types=1);

namespace Abeon\SDK\Events;

use Abeon\SDK\Config\AbeonConfig;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Drains `abeon_event_outbox` to RabbitMQ.
 *
 * Polls in batches, publishes each row to the configured exchange with
 * the event's routing key, marks `processed_at` on success. On failure,
 * increments `attempts`, sets `last_error`, and schedules `next_attempt_at`
 * with exponential backoff (2^n seconds). Rows exceeding `max_attempts`
 * stay in the table with their last error for manual triage (no automatic
 * DLQ at the publisher side — DLX is consumer-side only).
 */
class OutboxDrainer
{
    private LoggerInterface $logger;

    /** `spl_object_id` of the channel confirms were switched on for, or null. */
    private ?int $confirming = null;

    public function __construct(
        private readonly DatabaseManager $db,
        private readonly RabbitMq $rabbit,
        private readonly AbeonConfig $config,
        ?LoggerInterface $logger = null,
        private readonly ?EventSignature $signatures = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * Run one drain pass. Returns the number of rows processed (success + failure).
     * Claim under a lease, publish with nothing locked, then mark; the publish is
     * deliberately outside a transaction (docs/notes/outbox-drainer.md).
     */
    public function drainOnce(): int
    {
        // The channel first, then the claim: nothing is claimed unless there is somewhere
        // to publish to. See docs/notes/outbox-drainer.md.
        $channel  = $this->rabbit->channel();
        $rows     = $this->claimBatch();

        if ($rows === []) {
            return 0;
        }

        $exchange = $this->config->rabbitMqExchange();
        $count    = 0;

        // Publisher confirms: without them `basic_publish()` returns before the broker has
        // the message. See docs/notes/outbox-drainer.md.
        $this->enableConfirms($channel);

        /** @var list<OutboxRecord> $published */
        $published = [];

        foreach ($rows as $row) {
            $record = OutboxRecord::fromRow($row);

            try {
                $message = new AMQPMessage(
                    body: json_encode($this->signatures?->sign($record->envelope) ?? $record->envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    properties: [
                        'content_type'  => 'application/json',
                        'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                        'message_id'    => $record->eventId,
                        'timestamp'     => time(),
                    ],
                );

                $channel->basic_publish($message, $exchange, $record->routingKey);

                $published[] = $record;
            } catch (Throwable $e) {
                $this->markFailure($record, $e);
                $this->logger->error('outbox.publish.failed', [
                    'event_id'    => $record->eventId,
                    'routing_key' => $record->routingKey,
                    'attempts'    => $record->attempts + 1,
                    'error'       => $e->getMessage(),
                ]);
            }

            $count++;
        }

        $this->confirm($channel, $published);

        return $count;
    }

    /**
     * Wait for the broker to account for everything this pass published, and mark those rows
     * only then. Per batch rather than per message — see docs/notes/outbox-drainer.md.
     *
     * @param  list<OutboxRecord>  $published
     */
    private function confirm(AMQPChannel $channel, array $published): void
    {
        if ($published === []) {
            return;
        }

        try {
            $channel->wait_for_pending_acks($this->config->rabbitMqReadWriteTimeout());
        } catch (Throwable $e) {
            foreach ($published as $record) {
                $this->markFailure($record, $e);
            }

            $this->logger->error('outbox.publish.unconfirmed', [
                'count' => count($published),
                'error' => $e->getMessage(),
            ]);

            return;
        }

        foreach ($published as $record) {
            $this->markProcessed($record->id);
        }
    }

    private function enableConfirms(AMQPChannel $channel): void
    {
        $id = spl_object_id($channel);

        if ($this->confirming === $id) {
            return;
        }

        $channel->confirm_select();
        $this->confirming = $id;
    }

    public function run(int $maxIterations = 0): void
    {
        $iter = 0;
        $stop = false;

        if (function_exists('pcntl_signal') && function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, function () use (&$stop): void { $stop = true; });
            pcntl_signal(SIGINT,  function () use (&$stop): void { $stop = true; });
        }

        while (! $stop) {
            $processed = $this->drainOnce();
            $iter++;
            if ($maxIterations > 0 && $iter >= $maxIterations) {
                break;
            }
            if ($processed === 0) {
                sleep($this->config->outboxPollInterval());
            }
        }

        $this->rabbit->close();
    }

    /**
     * Take a batch and lease it, so no other drainer picks the same rows while they are
     * being published. The lease is `next_attempt_at`; `attempts` is not incremented here.
     * See docs/notes/outbox-drainer.md.
     *
     * @return list<object>
     */
    private function claimBatch(): array
    {
        return (array) $this->connection()->transaction(function (): array {
            $now = date('Y-m-d H:i:s');

            $query = $this->table()
                ->whereNull('processed_at')
                ->where(function (Builder $q) use ($now): void {
                    $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now);
                })
                ->where('attempts', '<', $this->config->outboxMaxAttempts())
                ->orderBy('id')
                ->limit($this->config->outboxBatchSize());

            $this->applyLock($query);

            $rows = $query->get()->all();

            if ($rows === []) {
                return [];
            }

            $this->table()
                ->whereIn('id', array_map(static fn (object $row): int => (int) $row->id, $rows))
                ->update(['next_attempt_at' => date('Y-m-d H:i:s', time() + $this->leaseSeconds())]);

            return $rows;
        });
    }

    /**
     * How long a claimed row stays off-limits to other drainers.
     * Derived from the AMQP timeout rather than configured — see docs/notes/outbox-drainer.md.
     */
    private function leaseSeconds(): int
    {
        return max(30, (int) ceil($this->config->rabbitMqReadWriteTimeout()) * 2);
    }

    /**
     * Keep a concurrent drainer replica off the rows being claimed, for the length of the
     * claim transaction only. `SKIP LOCKED` is opt-in — see docs/notes/outbox-drainer.md.
     */
    private function applyLock(Builder $query): void
    {
        $driver = $this->connection()->getDriverName();
        if ($driver === 'sqlite' || $driver === 'sqlsrv') {
            return;
        }

        if ($this->config->outboxSkipLocked()) {
            $query->lock('for update skip locked');
        } else {
            $query->lockForUpdate();
        }
    }

    private function markProcessed(int $id): void
    {
        $this->table()->where('id', $id)->update([
            'processed_at'    => date('Y-m-d H:i:s'),
            'last_error'      => null,
            'next_attempt_at' => null,
        ]);
    }

    private function markFailure(OutboxRecord $record, Throwable $e): void
    {
        $nextAttempts = $record->attempts + 1;
        $backoff      = min(300, 2 ** $nextAttempts);

        $this->table()->where('id', $record->id)->update([
            'attempts'        => $nextAttempts,
            'last_error'      => substr($e->getMessage(), 0, 1000),
            'next_attempt_at' => date('Y-m-d H:i:s', time() + $backoff),
        ]);
    }

    private function table(): Builder
    {
        return $this->connection()->table(OutboxPublisher::TABLE);
    }

    private function connection(): Connection
    {
        return $this->db->connection($this->config->outboxConnection());
    }
}
