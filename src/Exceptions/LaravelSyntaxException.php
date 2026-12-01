<?php

declare(strict_types=1);

namespace EugeneErg\LaravelSyntaxIcuI18nTranslator\Exceptions;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use RuntimeException;
use Throwable;

/**
 * A message that cannot be carried between Laravel syntax and ICU without changing what it shows.
 */
final class LaravelSyntaxException extends RuntimeException implements TranslatorExceptionInterface
{
    public static function noLaravelForm(string $what): self
    {
        return new self('Laravel messages have no form for ' . $what . '.');
    }

    public static function pipe(): self
    {
        return new self('Laravel reads "|" as a plural separator, so a message cannot contain it as text.');
    }

    public static function conditionLike(string $segment): self
    {
        return new self('Laravel would read the start of "' . $segment . '" as a plural condition.');
    }

    public static function tooManyNumbers(int $count, int $limit): self
    {
        return new self('The message needs ' . $count . ' exact numbers, more than the limit of ' . $limit . '.');
    }

    public static function boundTooLarge(float $bound, int $limit): self
    {
        return new self('A plural condition bound ' . $bound . ' is above the supported ' . $limit . '.');
    }

    public static function notReproduced(int $number): self
    {
        return new self('The Laravel form of the message does not show the same text for ' . $number . '.');
    }

    public static function invalid(string $message, Throwable $previous): self
    {
        return new self('Not a valid message: ' . $message, 0, $previous);
    }
}
