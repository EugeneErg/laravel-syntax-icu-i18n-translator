<?php

declare(strict_types=1);

namespace EugeneErg\LaravelSyntaxIcuI18nTranslator\Internal;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variable;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\Exceptions\LaravelSyntaxException;

use const PREG_SPLIT_DELIM_CAPTURE;

/**
 * ":name" placeholders and literal text of one Laravel message (or one plural form).
 *
 * ":name", ":Name" and ":NAME" stay three variables, as Laravel fills each with its own case.
 *
 * @internal
 */
final readonly class Placeholders
{
    public const PLURAL_VARIABLE = 'count';

    private const PLACEHOLDER = '/:([A-Za-z_][A-Za-z0-9_]*)/';

    private const NAME = '/\\A[A-Za-z_][A-Za-z0-9_]*\\z/';

    public function __construct(private Parser $parser = new Parser())
    {
    }

    /**
     * ICU source of the text; inside a plural form ":count" becomes "#" and a literal "#" is quoted.
     */
    public function toIcuSource(string $text, bool $inPlural): string
    {
        $pieces = preg_split(self::PLACEHOLDER, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $result = '';

        foreach ($pieces === false ? [$text] : $pieces as $position => $piece) {
            if ($position % 2 === 1) {
                $result .= $inPlural && $piece === self::PLURAL_VARIABLE ? '#' : '{' . $piece . '}';
            } else {
                $quoted = $this->parser->quote($piece);
                $result .= $inPlural ? str_replace('#', "'#'", $quoted) : $quoted;
            }
        }

        return $result;
    }

    /**
     * Laravel text of plain ICU elements: text and placeholders.
     *
     * @param string|null $plural the variable of the enclosing plural, shown as ":count"
     */
    public function fromIcu(Types $types, string|null $plural = null): string
    {
        return implode('', array_map(fn (ICUTypeInterface $type): string => $this->element($type, $plural), $types->types));
    }

    private function element(ICUTypeInterface $type, string|null $plural): string
    {
        if ($type instanceof Pattern || $type instanceof Text) {
            if (str_contains($type->value, '|')) {
                throw LaravelSyntaxException::pipe();
            }

            return $type->value;
        }

        if ($type instanceof Variable || ($type instanceof Number && $type->isPlain())) {
            $name = $type->value === $plural || $type->value === '#' ? self::PLURAL_VARIABLE : $type->value;

            if (preg_match(self::NAME, $name) !== 1) {
                throw LaravelSyntaxException::noLaravelForm('the placeholder {' . $name . '}');
            }

            return ':' . $name;
        }

        throw LaravelSyntaxException::noLaravelForm((string) new Types([$type]));
    }
}
