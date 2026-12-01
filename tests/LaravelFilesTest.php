<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\LaravelSyntax;
use EugeneErg\PhpArrayFormatterIcuI18nTranslator\PhpArrayFormatter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The whole path: a Laravel lang file in, translated by the core, a Laravel lang file out.
 *
 * @internal
 */
final class LaravelFilesTest extends TestCase
{
    private const SOURCE = <<<'PHP'
        <?php

        return [
            'hi' => 'Hello, :name',
            'apples' => '{0} No apples|[1,*] :count apples',
            'files' => ':count file|:count files',
        ];

        PHP;

    #[Test]
    public function aLangFileIsTranslatedAndWrittenInLaravelSyntax(): void
    {
        $memory = new InMemoryTranslator(
            ['php' => new PhpArrayFormatter(new LaravelSyntax())],
            ['Hello, ' => 'Привет, ', 'No apples' => 'Нет яблок', ' apples' => ' яблок', ' file' => ' файл', ' files' => ' файлов'],
        );
        $memory->translator->addFile('php', 'messages', self::SOURCE, 'en');

        $this->assertSame(self::SOURCE, $memory->translator->getFile('php', 'messages', 'en'));
        $this->assertSame(<<<'PHP'
            <?php

            return [
                'hi' => 'Привет, :name',
                'apples' => '{0} Нет яблок|[1,*] :count яблок',
                'files' => ':count файл|:count файлов|:count файлов',
            ];

            PHP, $memory->translator->getFile('php', 'messages', 'ru'));
    }

    #[Test]
    public function translationsAreImportedFromLaravelFiles(): void
    {
        $memory = new InMemoryTranslator(['php' => new PhpArrayFormatter(new LaravelSyntax())]);
        $memory->translator->addFile('php', 'messages', self::SOURCE, 'en');

        $memory->translator->importTranslations('php', 'messages', <<<'PHP'
            <?php

            return [
                'hi' => 'Привет, :name',
                'apples' => '{0} Нет яблок|[1,*] :count яблок',
                'files' => ':count файл|:count файла|:count файлов',
            ];

            PHP, 'ru');

        $this->assertStringContainsString("'files' => ':count файл|:count файла|:count файлов',", $memory->translator->getFile('php', 'messages', 'ru'));
        $this->assertSame([], $memory->machine->requests);
    }
}
