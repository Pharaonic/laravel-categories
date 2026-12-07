<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;

/**
 * Decides whether a change dispatches its event (the `events` option and the
 * scopes opened by Category::withoutCategoryEvents()), and dispatches it once the
 * outermost transaction on the connection commits.
 *
 * The decision is taken when the change is made, so a change made inside a
 * scope stays silent when its transaction commits after the scope ended.
 *
 * @internal
 */
final class EventSwitch
{
    private static int $suppressed = 0;

    /**
     * Run the callback with package events suppressed. Scopes nest, and the
     * previous state comes back even when the callback throws.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function suppress(callable $callback): mixed
    {
        self::$suppressed++;

        try {
            return $callback();
        } finally {
            self::$suppressed--;
        }
    }

    /**
     * Whether a change made now dispatches its event.
     */
    public static function enabled(): bool
    {
        return self::$suppressed === 0 && (bool) Config::get('pharaonic.categories.events', true);
    }

    /**
     * Dispatch the event after the connection's outermost transaction commits,
     * or now when none is open. Nothing happens when events are off now.
     */
    public static function dispatch(ConnectionInterface $connection, object $event): void
    {
        if (! self::enabled()) {
            return;
        }

        Transactions::current()->afterCommit($connection, static function () use ($event): void {
            Event::dispatch($event);
        });
    }
}
