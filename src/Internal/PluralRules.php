<?php

declare(strict_types=1);

namespace EugeneErg\LaravelSyntaxIcuI18nTranslator\Internal;

use EugeneErg\LaravelSyntaxIcuI18nTranslator\Exceptions\LaravelSyntaxException;
use Illuminate\Translation\MessageSelector;
use MessageFormatter;

use function is_string;

/**
 * Both plural systems, asked rather than re-implemented: Laravel's own MessageSelector
 * and the CLDR categories of php-intl.
 *
 * Laravel rules are periodic (mod 10, mod 100), so whole numbers are compared over a scan
 * range that covers every period, plus a few large numbers.
 *
 * @internal
 */
final class PluralRules
{
    public const MAX_BOUND = 100_000;

    private const CATEGORIES = '{n, plural, zero{zero} one{one} two{two} few{few} many{many} other{other}}';

    private const MIN_SCAN = 1_099;

    private const LARGE = [10_000, 100_000, 1_000_000, 2_000_000, 10_000_000];

    /**
     * @var array<string, array<int, string>>
     */
    private array $categories = [];

    public function __construct(private readonly MessageSelector $selector = new MessageSelector())
    {
    }

    /**
     * The text seen most often, the first one on a tie.
     *
     * @param non-empty-list<string> $values
     */
    public static function mostCommon(array $values): string
    {
        $counts = array_count_values($values);
        $best = $values[0];

        foreach ($values as $value) {
            if ($counts[$value] > $counts[$best]) {
                $best = $value;
            }
        }

        return $best;
    }

    /**
     * Whole numbers to compare: 0…max(1099, bound + 200) and a few large ones.
     *
     * @return non-empty-list<int>
     */
    public function samples(float $bound): array
    {
        if ($bound > self::MAX_BOUND) {
            throw LaravelSyntaxException::boundTooLarge($bound, self::MAX_BOUND);
        }
        $last = max(self::MIN_SCAN, (int) ceil($bound) + 200);

        return [...range(0, $last), ...array_values(array_filter(self::LARGE, static fn (int $n): bool => $n > $last))];
    }

    /**
     * What Laravel's trans_choice() shows for the number, before replacements, without spaces at its ends.
     *
     * Laravel trims a form chosen by a condition, but not one it falls back to when no condition matches:
     * "{1} :count file|[2,*] :count files" shows " 0 files" for 0. Such spaces are not part of the text, and no
     * line could show them again for a number that has a condition of its own.
     */
    public function choose(string $line, int $number, string $locale): string
    {
        $chosen = $this->selector->choose($line, $number, $locale);

        return is_string($chosen) ? trim($chosen) : '';
    }

    public function index(string $locale, int $number): int
    {
        return $this->selector->getPluralIndex($locale, $number);
    }

    /**
     * CLDR plural category of a whole number.
     */
    public function category(string $locale, int $number): string
    {
        if (!isset($this->categories[$locale][$number])) {
            $formatter = MessageFormatter::create(str_replace('-', '_', $locale), self::CATEGORIES);
            $category = $formatter->format(['n' => $number]);
            $this->categories[$locale][$number] = is_string($category) ? $category : 'other';
        }

        return $this->categories[$locale][$number];
    }
}
