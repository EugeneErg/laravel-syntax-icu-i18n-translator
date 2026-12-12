<?php

declare(strict_types=1);

namespace EugeneErg\LaravelSyntaxIcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\Syntax\MessageSyntaxInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Plural;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Exceptions\ExceptionInterface;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\Exceptions\LaravelSyntaxException;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\Internal\Placeholders;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\Internal\PluralExporter;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\Internal\PluralImporter;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\Internal\PluralRules;
use Illuminate\Translation\MessageSelector;

use function array_slice;
use function count;

/**
 * Messages as Laravel writes them: ":name" placeholders, and "a|b" plurals with "{0}" and
 * "[2,19]" conditions for trans_choice().
 *
 * A line with "|" is a plural over :count. Its ICU form shows, for every whole number,
 * the same text Laravel's MessageSelector shows; back to Laravel, the line is rebuilt and
 * checked against MessageSelector before it is written.
 */
final readonly class LaravelSyntax implements MessageSyntaxInterface
{
    private PluralImporter $importer;

    private PluralExporter $exporter;

    public function __construct(
        private Parser $parser = new Parser(),
        private Placeholders $placeholders = new Placeholders(),
        MessageSelector $selector = new MessageSelector(),
    ) {
        $rules = new PluralRules($selector);
        $this->importer = new PluralImporter($rules, $placeholders);
        $this->exporter = new PluralExporter($rules, $placeholders);
    }

    public function toIcu(string $message, string $locale): Types
    {
        $source = str_contains($message, '|')
            ? $this->importer->toIcuSource($message, $locale)
            : $this->placeholders->toIcuSource($message, false);

        try {
            return $this->parser->parse($source);
        } catch (ExceptionInterface $exception) {
            throw LaravelSyntaxException::invalid($message, $exception);
        }
    }

    public function fromIcu(Types $message, string $locale): string
    {
        $selects = array_keys(array_filter($message->types, static fn (object $type): bool => $type instanceof AbstractSelect));

        if ($selects === []) {
            return $this->placeholders->fromIcu($message);
        }
        $position = $selects[0];
        $plural = $message->types[$position];

        if (count($selects) > 1 || !$plural instanceof Plural) {
            throw LaravelSyntaxException::noLaravelForm('a select, a selectordinal or several plurals in one message');
        }
        // Laravel has whole-line forms only: the text around the plural goes into each of them
        $before = array_slice($message->types, 0, $position);
        $after = array_slice($message->types, $position + 1);

        return $this->exporter->fromIcu(
            $plural->mapOptions(static fn (Types $option): Types => new Types([...$before, ...$option->types, ...$after])),
            $locale,
        );
    }
}
