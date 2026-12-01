<?php

declare(strict_types=1);

namespace EugeneErg\LaravelSyntaxIcuI18nTranslator\Internal;

use EugeneErg\LaravelSyntaxIcuI18nTranslator\Exceptions\LaravelSyntaxException;

use function count;

use const ARRAY_FILTER_USE_BOTH;

/**
 * A Laravel plural line ("apple|apples", "{0} none|[1,19] some|[20,*] many") as ICU source.
 *
 * Whatever Laravel shows for each whole number is what the ICU message shows: the form
 * most numbers of a CLDR category get becomes that category, the rest become "=N".
 *
 * @internal
 */
final readonly class PluralImporter
{
    public const MAX_NUMBERS = 1_000;

    private const CONDITION = '/^\\s*[\\{\\[]\\s*([-?\\d|*,.*]*)\\s*[\\}\\]]/';

    public function __construct(private PluralRules $rules, private Placeholders $placeholders)
    {
    }

    public function toIcuSource(string $line, string $locale): string
    {
        $bound = $this->bound($line);
        $samples = $this->rules->samples($bound);
        $texts = [];
        $categories = [];

        foreach ($samples as $number) {
            $texts[$number] = $this->rules->choose($line, $number, $locale);
            $categories[$number] = $this->rules->category($locale, $number);
        }
        $options = $this->categoryOptions($texts, $categories, $bound);
        $options['other'] ??= $texts[max($samples)]; // no whole number is "other" (ru, pl): the form of large numbers
        $numbers = array_filter(
            $texts,
            static fn (string $text, int $number): bool => $text !== $options[$categories[$number]],
            ARRAY_FILTER_USE_BOTH,
        );

        if (count($numbers) > self::MAX_NUMBERS) {
            throw LaravelSyntaxException::tooManyNumbers(count($numbers), self::MAX_NUMBERS);
        }
        $source = [];

        foreach ($numbers as $number => $text) {
            $source[] = '=' . $number . ' {' . $this->placeholders->toIcuSource($text, true) . '}';
        }

        foreach (['zero', 'one', 'two', 'few', 'many', 'other'] as $category) {
            if (isset($options[$category])) {
                $source[] = $category . ' {' . $this->placeholders->toIcuSource($options[$category], true) . '}';
            }
        }

        return '{' . Placeholders::PLURAL_VARIABLE . ', plural, ' . implode(' ', $source) . '}';
    }

    /**
     * The largest number written in a condition: past it only the plural rules decide.
     */
    private function bound(string $line): float
    {
        $bound = 0.0;

        foreach (explode('|', $line) as $segment) {
            if (preg_match(self::CONDITION, $segment, $condition) === 1
                && preg_match_all('/\\d+(?:\\.\\d+)?/', $condition[1], $numbers) > 0
            ) {
                $bound = max($bound, ...array_map('floatval', $numbers[0]));
            }
        }

        return $bound;
    }

    /**
     * @param array<int, string> $texts
     * @param array<int, string> $categories
     *
     * @return array<string, string>
     */
    private function categoryOptions(array $texts, array $categories, float $bound): array
    {
        $all = [];
        $beyond = [];

        foreach ($texts as $number => $text) {
            $all[$categories[$number]][] = $text;

            if ($number > $bound) {
                $beyond[$categories[$number]][] = $text;
            }
        }
        $options = [];

        foreach ($all as $category => $texts) {
            $options[$category] = PluralRules::mostCommon($beyond[$category] ?? $texts);
        }

        return $options;
    }
}
