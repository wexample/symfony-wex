<?php

declare(strict_types=1);

namespace Wexample\SymfonyWex\Tests\Unit\Service\FormProcessor;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Uid\Uuid;
use Wexample\PhpWex\Helper\WorkdirHelper;
use Wexample\SymfonyWex\Entity\App;
use Wexample\SymfonyWex\Entity\Process;
use Wexample\SymfonyWex\Interface\AutoCommitSettingsInterface;
use Wexample\SymfonyWex\Repository\AppRepository;
use Wexample\SymfonyWex\Repository\SelectionRepository;
use Wexample\SymfonyWex\Service\AgentServerClient;
use Wexample\SymfonyWex\Service\FormProcessor\ProcessFormProcessor;
use Wexample\SymfonyWex\Service\ProcessHydrator;
use Wexample\SymfonyWex\Service\ProcessRecordProjector;
use Wexample\SymfonyWex\Service\WorkdirDataReader;

class ProcessFormProcessorTest extends TestCase
{
    private string $appPath;

    private string $recordPath;

    protected function setUp(): void
    {
        $this->appPath = sys_get_temp_dir().'/'.uniqid('app', true);
        $this->recordPath = (new WorkdirDataReader())->recordPath($this->appPath, 'process', Uuid::v4()->toRfc4122());

        mkdir(dirname($this->recordPath), recursive: true);
        file_put_contents($this->recordPath, WorkdirDataReader::encode([ProcessHydrator::KEY_TITLE => 'Lint']));
    }

    protected function tearDown(): void
    {
        unlink($this->recordPath);
        rmdir(dirname($this->recordPath));
        rmdir(dirname($this->recordPath, 2));
        rmdir(WorkdirHelper::workdirPath($this->appPath));
        rmdir($this->appPath);
    }

    public function testAnEmptyMappingTypedInTheOptionsIsSentAsAMapping(): void
    {
        $this->assertSame(
            '{"env":{},"only":[],"level":2,"rules":{"line":{"max":120}}}',
            $this->optionsSentFor('{"env": {}, "only": [], "level": 2, "rules": {"line": {"max": 120}}}')
        );
    }

    public function testNoOptionsAreSentAsAnEmptyMapping(): void
    {
        $this->assertSame('{}', $this->optionsSentFor(''));
    }

    /**
     * What wex is told the options are, once the form holding that text is
     * saved.
     */
    private function optionsSentFor(string $options): string
    {
        $process = (new Process($this->recordPath))
            ->setApp(new App($this->appPath))
            ->setTitle('Lint')
            ->setType('lint')
            ->setOptions($options);

        $sent = null;
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = json_decode($options['body'], true, flags: JSON_THROW_ON_ERROR);

            return new MockResponse(json_encode(['content' => null]));
        });

        $reader = new WorkdirDataReader();
        $form = $this->createStub(FormInterface::class);
        $form->method('getData')->willReturn($process);

        (new ProcessFormProcessor(
            $this->createStub(FormFactoryInterface::class),
            new RequestStack(),
            $this->createStub(UrlGeneratorInterface::class),
            new AgentServerClient($httpClient, new NullLogger(), 'http://agent.test', 'token'),
            $this->createStub(AutoCommitSettingsInterface::class),
            new ProcessRecordProjector(
                $reader,
                new ProcessHydrator($this->createStub(SelectionRepository::class), $this->createStub(AppRepository::class), $reader),
                $this->createStub(EntityManagerInterface::class),
            ),
        ))->onValid($form);

        $this->assertSame('process::process/update', $sent['command']);

        return $sent['arguments']['options'];
    }
}
