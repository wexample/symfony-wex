<?php

declare(strict_types=1);

namespace Wexample\SymfonyWex\Tests\Unit\Service;

use JsonException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Wexample\PhpWex\Helper\WorkdirHelper;
use Wexample\SymfonyWex\Service\WorkdirDataReader;

class WorkdirDataReaderTest extends TestCase
{
    public function testAnEmptyRecordHoldsNoValues(): void
    {
        $this->assertSame([], WorkdirDataReader::decode(''));
        $this->assertSame([], WorkdirDataReader::decode("  \n"));
        $this->assertSame([], WorkdirDataReader::decode('null'));
    }

    public function testAnInvalidRecordIsRefused(): void
    {
        $this->expectException(JsonException::class);

        WorkdirDataReader::decode('{"title":');
    }

    public function testAnInvalidRecordAmongOthersIsNamedByItsFile(): void
    {
        $app = sys_get_temp_dir().'/'.uniqid('app', true);
        $directory = WorkdirHelper::workdirPath($app).'/'.WorkdirDataReader::DIRECTORY.'/process';
        mkdir($directory, recursive: true);
        file_put_contents($directory.'/a.json', WorkdirDataReader::encode(['title' => 'Sound']));
        // As a merge left it.
        file_put_contents($directory.'/b.json', "<<<<<<< HEAD\n{\"title\": \"Ours\"}\n=======\n{\"title\": \"Theirs\"}\n>>>>>>> other\n");

        try {
            (new WorkdirDataReader())->readAll($app, 'process');
            $this->fail('The record a merge left in conflict was read.');
        } catch (JsonException $exception) {
            $this->assertStringContainsString($directory.'/b.json', $exception->getMessage());
        } finally {
            unlink($directory.'/a.json');
            unlink($directory.'/b.json');
            rmdir($directory);
            rmdir(dirname($directory));
            rmdir(dirname($directory, 2));
            rmdir($app);
        }
    }

    public function testARecordWrittenAgainIsToldApartByItsStamp(): void
    {
        $app = sys_get_temp_dir().'/'.uniqid('app', true);
        $directory = WorkdirHelper::workdirPath($app).'/'.WorkdirDataReader::DIRECTORY.'/task';
        $reader = new WorkdirDataReader();

        $this->assertSame([], $reader->stamps($app, 'task'));

        mkdir($directory, recursive: true);
        file_put_contents($directory.'/a.json', '{}');
        file_put_contents($directory.'/b.json', '{}');

        try {
            $before = $reader->stamps($app, 'task');
            $this->assertSame($before, $reader->stamps($app, 'task'));

            file_put_contents($directory.'/b.json', '{"title": "Longer"}');

            $this->assertSame([$directory.'/b.json'], array_keys(array_diff_assoc($reader->stamps($app, 'task'), $before)));
        } finally {
            unlink($directory.'/a.json');
            unlink($directory.'/b.json');
            rmdir($directory);
            rmdir(dirname($directory));
            rmdir(dirname($directory, 2));
            rmdir($app);
        }
    }

    public function testARecordThatCannotBeReadIsNotAnEmptyOne(): void
    {
        $file = sys_get_temp_dir().'/'.uniqid('record', true).'.json';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($file);

        (new WorkdirDataReader())->read($file);
    }

    public function testEncodeKeepsSlashesAndAccentsAndIndentsByFour(): void
    {
        $text = WorkdirDataReader::encode(['path' => 'src/a.php', 'title' => 'Étape']);

        $this->assertSame("{\n    \"path\": \"src/a.php\",\n    \"title\": \"Étape\"\n}\n", $text);
    }

    public function testEncodeAndDecodeRoundTrip(): void
    {
        $values = ['name' => 'run', 'items' => ['a', 'b'], 'nested' => ['done' => 2]];

        $this->assertSame($values, WorkdirDataReader::decode(WorkdirDataReader::encode($values)));
    }

    public function testTheAppIsFourLevelsAboveARecord(): void
    {
        $this->assertSame('/srv/app', (new WorkdirDataReader())->appPath('/srv/app/.wex/data/selection/x.json'));
    }
}
