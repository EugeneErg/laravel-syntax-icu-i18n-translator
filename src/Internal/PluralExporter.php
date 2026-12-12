<?php

declare(strict_types=1);

namespace EugeneErg\LaravelSyntaxIcuI18nTranslator\Internal;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Plural;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\Exceptions\LaravelSyntaxException;

use function count;

/**
 * An ICU plural as a Laravel line: one form per Laravel plural index, then "{N}" and "[a,b]"
 * for the numbers whose text differs from their form.
 *
 * The line is checked against Laravel's own MessageSelector before it is returned.
 *
 * @internal
 */
final readonly class PluralExporter
{
    private const CONDITION = '/^\\s*[\\{\\[]\\s*[-?\\d|*,.*]*\\s*[\\}\\]]/';

    public function __construct(private PluralRules $rules, private Placeholders $placeholders)
    {
    }

    public function fromIcu(Plural $plural, string $locale): string
    {
        if ($plural->value !== Placeholders::PLURAL_VARIABLE) {
            throw LaravelSyntaxException::noLaravelForm('a plural over {' . $plural->value . '}: trans_choice() counts :count');
        }

        if ($plural->offset !== 0) {
            throw LaravelSyntaxException::noLaravelForm('a plural offset');
        }
        // spaces at the ends of a form are not shown by Laravel for a number with a condition (see PluralRules::choose())
        $options = array_map(fn (Types $option): string => trim($this->placeholders->fromIcu($option, $plural->value)), $plural->getOptions());
        $bound = (float) max([0, ...array_map('intval', array_keys($plural->numbers))]);
        $texts = [];
        $indexes = [];

        foreach ($this->rules->samples($bound) as $number) {
            $texts[$number] = $options['=' . $number] ?? $options[$this->rules->category($locale, $number)] ?? $options['other'];
            $indexes[$number] = $this->rules->index($locale, $number);
        }
        $forms = $this->forms($texts, $indexes, $bound);

        foreach ($forms as $form) {
            if (preg_match(self::CONDITION, $form) === 1) {
                throw LaravelSyntaxException::conditionLike($form);
            }
        }
        $conditions = $this->conditions($texts, $indexes, $forms);

        $difference = 0;

        foreach ($this->candidates($forms, $conditions, $texts) as $line) {
            $difference = $this->firstDifference($line, $texts, $locale);

            if ($difference === null) {
                return $line;
            }
        }

        throw LaravelSyntaxException::notReproduced($difference);
    }

    /**
     * Lines to try, the shortest first. With one text for every form, the conditions come first
     * and "[N,*]" catches the rest, as people write it: "{0} None|[1,*] :count items".
     *
     * @param list<string> $forms
     * @param list<string> $conditions
     * @param array<int, string> $texts
     *
     * @return list<string>
     */
    private function candidates(array $forms, array $conditions, array $texts): array
    {
        $lines = [];

        if ($conditions !== [] && count(array_unique($forms)) === 1) {
            $from = array_search($forms[0], $texts, true);
            $lines[] = implode('|', [...$conditions, '[' . (int) $from . ',*] ' . $forms[0]]);
        }
        $lines[] = implode('|', [...$forms, ...$conditions]);

        return $lines;
    }

    /**
     * @param array<int, string> $texts
     */
    private function firstDifference(string $line, array $texts, string $locale): int|null
    {
        foreach ($texts as $number => $text) {
            if ($this->rules->choose($line, $number, $locale) !== $text) {
                return $number;
            }
        }

        return null;
    }

    /**
     * The text of each Laravel plural index: what most numbers past the exact ones show.
     *
     * @param array<int, string> $texts
     * @param array<int, int> $indexes
     *
     * @return list<string>
     */
    private function forms(array $texts, array $indexes, float $bound): array
    {
        $all = [];
        $beyond = [];

        foreach ($texts as $number => $text) {
            $all[$indexes[$number]][] = $text;

            if ($number > $bound) {
                $beyond[$indexes[$number]][] = $text;
            }
        }
        ksort($all);
        $forms = [];

        foreach ($all as $index => $texts) {
            $forms[] = PluralRules::mostCommon($beyond[$index] ?? $texts);
        }

        return $forms;
    }

    /**
     * "{N}" and "[a,b]" segments for numbers whose text differs from their form.
     *
     * A run of one text goes on over numbers whose form already shows it ("[1,19] some" rather
     * than "[2,19] some" when 1 is "some" anyway), as long as it starts and ends on numbers of that text.
     *
     * @param array<int, string> $texts
     * @param array<int, int> $indexes
     * @param list<string> $forms
     *
     * @return list<string>
     */
    private function conditions(array $texts, array $indexes, array $forms): array
    {
        $runs = [];
        $run = null;
        $previous = null;

        foreach ($texts as $number => $text) {
            $differs = $text !== ($forms[$indexes[$number]] ?? $forms[0]);

            if ($run !== null && $run['text'] === $text && $previous === $number - 1) {
                $run['to'] = $differs ? $number : $run['to'];
            } else {
                if ($run !== null) {
                    $runs[] = $run;
                }
                $run = $differs ? ['from' => $this->runStart($texts, $number, $runs), 'to' => $number, 'text' => $text] : null;
            }
            $previous = $number;
        }

        if ($run !== null) {
            $runs[] = $run;
        }

        if (count($runs) > PluralImporter::MAX_NUMBERS) {
            throw LaravelSyntaxException::tooManyNumbers(count($runs), PluralImporter::MAX_NUMBERS);
        }

        return array_map(
            static fn (array $run): string => ($run['from'] === $run['to'] ? '{' . $run['from'] . '}' : '[' . $run['from'] . ',' . $run['to'] . ']') . ' ' . $run['text'],
            $runs,
        );
    }

    /**
     * The first of the numbers right before this one that show the same text and are free.
     *
     * @param array<int, string> $texts
     * @param list<array{from: int, to: int, text: string}> $runs
     */
    private function runStart(array $texts, int $number, array $runs): int
    {
        $taken = $runs === [] ? -1 : $runs[array_key_last($runs)]['to'];
        $from = $number;

        while ($from - 1 > $taken && ($texts[$from - 1] ?? null) === $texts[$number]) {
            --$from;
        }

        return $from;
    }
}
