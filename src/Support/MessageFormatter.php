<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Illuminate\Container\Container;
use Illuminate\Contracts\Translation\Translator;

/**
 * The package's messages in the current locale, from resources/lang under the
 * "categories" namespace, formatted when they are raised.
 *
 * @internal
 */
final class MessageFormatter
{
    /**
     * @param  array<string, int|string>  $replace
     */
    public static function format(string $key, array $replace = []): string
    {
        $container = Container::getInstance();

        if ($container->bound('translator')) {
            $translator = $container->make('translator');

            if ($translator instanceof Translator) {
                $message = $translator->get('categories::messages.'.$key, $replace);

                if (is_string($message) && $message !== 'categories::messages.'.$key) {
                    return $message;
                }
            }
        }

        // No translator, or no line for the key: the English line.
        $lines = require __DIR__.'/../../resources/lang/en/messages.php';
        $message = is_array($lines) && isset($lines[$key]) && is_string($lines[$key]) ? $lines[$key] : $key;

        foreach ($replace as $name => $value) {
            $message = str_replace(':'.$name, (string) $value, $message);
        }

        return $message;
    }
}
