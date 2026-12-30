<?php

declare(strict_types=1);

namespace Wexample\SymfonyWex\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Wexample\PhpWex\Helper\WorkdirHelper;
use Wexample\SymfonyWex\Service\WorkdirReader;

class WorkdirReaderTest extends TestCase
{
    private string $app;

    protected function setUp(): void
    {
        $this->app = sys_get_temp_dir().'/'.uniqid('app', true);
        mkdir($this->app);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->app);
    }

    public function testAnAppDeclaringNoSuiteHoldsNoPackage(): void
    {
        mkdir($this->app.'/packages/one', recursive: true);
        $this->assertSame([], (new WorkdirReader())->findPackagePaths($this->app));

        $this->configure("global:\n  name: shop\n");
        $this->assertSame([], (new WorkdirReader())->findPackagePaths($this->app));
    }

    public function testASuiteHoldsTheDirectoriesItsLocationsMatch(): void
    {
        $this->configure("package_suite:\n  location:\n    - packages/*\n    - wex/*\n");
        mkdir($this->app.'/wex/core', recursive: true);
        mkdir($this->app.'/packages/two', recursive: true);
        mkdir($this->app.'/packages/one');
        mkdir($this->app.'/elsewhere/three', recursive: true);
        touch($this->app.'/packages/notes.md');

        $this->assertSame(
            [$this->app.'/packages/one', $this->app.'/packages/two', $this->app.'/wex/core'],
            (new WorkdirReader())->findPackagePaths($this->app)
        );
    }

    private function configure(string $config): void
    {
        $directory = WorkdirHelper::workdirPath($this->app);
        mkdir($directory);
        file_put_contents($directory.'/'.WorkdirReader::CONFIG_FILE_NAME, $config);
    }
}
