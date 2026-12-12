<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\Exceptions\LaravelSyntaxException;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\LaravelSyntax;
use Illuminate\Translation\MessageSelector;
use MessageFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class LaravelSyntaxTest extends TestCase
{
    private const ARGUMENTS = ['name' => 'ann', 'Name' => 'Ann', 'NAME' => 'ANN'];

    private LaravelSyntax $syntax;

    protected function setUp(): void
    {
        $this->syntax = new LaravelSyntax();
    }

    #[Test]
    #[DataProvider('provideRoundTripCases')]
    public function roundTrip(string $locale, string $laravel, string $icu): void
    {
        $types = $this->syntax->toIcu($laravel, $locale);

        $this->assertSame($icu, (string) $types);
        $this->assertSame($laravel, $this->syntax->fromIcu($types, $locale));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideRoundTripCases(): iterable
    {
        yield 'text' => ['en', 'Hello', 'Hello'];

        yield 'placeholders keep their case' => ['en', 'Hi :name, :Name, :NAME', 'Hi {name}, {Name}, {NAME}'];

        yield 'ICU syntax characters are text' => ['en', "It's {x} #1", "It's '{'x'}' #1"];

        yield 'a colon before a digit is text' => ['en', 'At 10:30', 'At 10:30'];

        yield 'two forms' => ['en', 'apple|apples', '{count, plural, one {apple} other {apples}}'];

        yield 'count is #' => ['en', ':count apple|:count apples', '{count, plural, one {# apple} other {# apples}}'];

        yield 'three forms' => ['ru', 'яблоко|яблока|яблок', '{count, plural, one {яблоко} few {яблока} many {яблок} other {яблок}}'];

        yield 'conditions and a catch-all' => ['en', '{0} None|[1,*] :count items', '{count, plural, =0 {None} one {# items} other {# items}}'];

        yield 'a literal # in a form' => ['en', '#:count|#:count', "{count, plural, one {'#'#} other {'#'#}}"];

        yield 'one form only' => ['ja', 'りんご', 'りんご'];
    }

    /**
     * The ICU message shows what trans_choice() shows, for every number.
     */
    #[Test]
    #[DataProvider('provideToIcuShowsWhatLaravelShowsCases')]
    public function toIcuShowsWhatLaravelShows(string $locale, string $line): void
    {
        $icu = (string) $this->syntax->toIcu($line, $locale);

        foreach ([...range(0, 999), 10_000, 1_000_000] as $number) {
            $this->assertSame($this->laravel($line, $number, $locale), $this->icu($icu, $number, $locale), $icu . ' for ' . $number);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideToIcuShowsWhatLaravelShowsCases(): iterable
    {
        yield 'en' => ['en', 'There is one apple|There are :count apples, :name'];

        yield 'ranges' => ['en', '{0} none|[1,19] some|[20,*] many'];

        yield 'open start' => ['en', '[*,3] few|[4,*] :count'];

        yield 'a form shadowed by a condition' => ['en', '{0} No apples|:count apple|:count apples'];

        yield 'ru' => ['ru', ':count яблоко|:count яблока|:count яблок'];

        yield 'fr counts 0 as one' => ['fr', 'pomme|pommes'];

        yield 'pl' => ['pl', 'plik|pliki|plików|{0} brak'];

        yield 'ar' => ['ar', 'a|b|c|d|e|f'];

        yield 'mk differs from CLDR' => ['mk', 'еден|многу'];

        yield 'unknown locale takes the first form' => ['xx', 'one|many'];

        yield 'conditions only' => ['en', '{1} one|[2,5] some'];

        yield 'spaces around forms' => ['en', ' apple | apples '];

        yield 'a number no condition matches' => ['en', '{1} :count file was deleted|[2,*] :count files were deleted'];
    }

    /**
     * The Laravel line shows what the ICU message shows, for every number.
     */
    #[Test]
    #[DataProvider('provideFromIcuShowsWhatIcuShowsCases')]
    public function fromIcuShowsWhatIcuShows(string $locale, string $icu): void
    {
        $line = $this->syntax->fromIcu((new Parser())->parse($icu), $locale);

        foreach ([...range(0, 999), 10_000, 1_000_000] as $number) {
            $this->assertSame($this->icu($icu, $number, $locale), $this->laravel($line, $number, $locale), $line . ' for ' . $number);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideFromIcuShowsWhatIcuShowsCases(): iterable
    {
        yield 'text around a plural' => ['en', 'You have {count, plural, =0 {no apples} one {# apple} other {# apples}} left, {name}'];

        yield 'ru' => ['ru', '{count, plural, one {# файл} few {# файла} many {# файлов} other {# файла}}'];

        yield 'ru without few and many' => ['ru', '{count, plural, one {# файл} other {# файлов}}'];

        yield 'exact numbers' => ['en', '{count, plural, =0 {none} =5 {five} =6 {five} =7 {seven} other {#}}'];

        yield 'one text everywhere but zero' => ['en', '{count, plural, =0 {none} other {# items}}'];

        yield 'cy' => ['cy', '{count, plural, zero {0} one {1} two {2} few {3} many {6} other {x}}'];

        yield 'a plain number' => ['en', '{count, plural, one {{count, number} item} other {# items}}'];

        yield 'one form language' => ['ja', '{count, plural, other {# 個}}'];

        yield 'one form language with an exception' => ['ja', '{count, plural, =1 {一つ} other {# 個}}'];

        yield 'spaces around a form' => ['ru', '{count, plural, =0 { # файлов удалено} one {# файл удалён} few {# файла удалены} many {# файлов удалены} other {# файла удалены}}'];
    }

    /**
     * The line is checked against Laravel itself: should a Laravel version choose otherwise, the line is not written.
     */
    #[Test]
    public function aLineLaravelShowsOtherwiseIsRefused(): void
    {
        $selector = new class() extends MessageSelector {
            public function choose($line, $number, $locale)
            {
                return $number === 7 ? 'seven' : parent::choose($line, $number, $locale);
            }
        };
        $syntax = new LaravelSyntax(selector: $selector);

        $this->expectException(LaravelSyntaxException::class);
        $this->expectExceptionMessage('The Laravel form of the message does not show the same text for 7.');

        $syntax->fromIcu((new Parser())->parse('{count, plural, one {# apple} other {# apples}}'), 'en');
    }

    #[Test]
    public function rangesComeBackAsRanges(): void
    {
        $this->assertSame(
            'some|many|{0} none|[1,19] some',
            $this->syntax->fromIcu($this->syntax->toIcu('{0} none|[1,19] some|[20,*] many', 'en'), 'en'),
        );
    }

    #[Test]
    #[DataProvider('provideUnsupportedIcuIsRefusedCases')]
    public function unsupportedIcuIsRefused(string $icu, string $reason): void
    {
        $this->expectException(LaravelSyntaxException::class);
        $this->expectExceptionMessage($reason);

        $this->syntax->fromIcu((new Parser())->parse($icu), 'en');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideUnsupportedIcuIsRefusedCases(): iterable
    {
        yield 'select' => ['{g, select, male {he} other {they}}', 'no form'];

        yield 'two plurals' => ['{count, plural, other {#}} {count, plural, other {#}}', 'no form'];

        yield 'selectordinal' => ['{count, selectordinal, other {#th}}', 'no form'];

        yield 'plural over another variable' => ['{n, plural, other {#}}', ':count'];

        yield 'offset' => ['{count, plural, offset:1 other {#}}', 'offset'];

        yield 'date' => ['{d, date}', 'no form'];

        yield 'formatted number' => ['{n, number, percent}', 'no form'];

        yield 'nested select' => ['{count, plural, other {{g, select, other {x}}}}', 'no form'];

        yield 'a pipe in text' => ['a | b', '"|"'];

        yield 'a placeholder Laravel cannot name' => ['{0}', 'placeholder'];

        yield 'a form that looks like a condition' => ['{count, plural, one {[1] x} other {y}}', 'condition'];
    }

    #[Test]
    public function tooManyExactNumbersAreRefused(): void
    {
        $options = '';

        for ($number = 0; $number <= 2_004; $number += 2) {
            $options .= '=' . $number . ' {x} ';
        }

        $this->expectException(LaravelSyntaxException::class);
        $this->expectExceptionMessage('limit of 1000');

        $this->syntax->fromIcu((new Parser())->parse('{count, plural, ' . $options . 'other {y}}'), 'en');
    }

    #[Test]
    public function tooManyLaravelConditionsAreRefused(): void
    {
        $this->expectException(LaravelSyntaxException::class);
        $this->expectExceptionMessage('limit of 1000');

        $this->syntax->toIcu(implode('|', array_map(static fn (int $n): string => '{' . (2 * $n) . '} x', range(0, 1_001))) . '|[0,*] y', 'en');
    }

    #[Test]
    public function hugeBoundsAreRefused(): void
    {
        $this->expectException(LaravelSyntaxException::class);
        $this->expectExceptionMessage('above the supported');

        $this->syntax->toIcu('[0,1000000] a|b', 'en');
    }

    private function laravel(string $line, int $number, string $locale): string
    {
        $chosen = (new MessageSelector())->choose($line, $number, $locale);
        $this->assertIsString($chosen);
        $replace = [':count' => (string) $number];

        foreach (self::ARGUMENTS as $name => $value) {
            $replace[':' . $name] = $value;
        }

        // spaces at the ends of a form are not part of it (see PluralRules::choose())
        return strtr(trim($chosen), $replace);
    }

    private function icu(string $icu, int $number, string $locale): string
    {
        $formatter = MessageFormatter::create($locale, $icu);
        $result = $formatter->format(['count' => $number, ...self::ARGUMENTS]);
        $this->assertIsString($result, $icu);
        $result = trim($result);

        // "#" groups digits ("10,000"); Laravel shows the bare number, and so does the line written back
        return (string) preg_replace('/(?<=\\d)[,.\\x{00A0}\\x{202F}](?=\\d{3})/u', '', $result);
    }
}
