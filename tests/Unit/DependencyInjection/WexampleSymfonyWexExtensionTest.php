<?php

declare(strict_types=1);

namespace Wexample\SymfonyWex\Tests\Unit\DependencyInjection;

use ErrorException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Wexample\SymfonyWex\DependencyInjection\WexampleSymfonyWexExtension;

class WexampleSymfonyWexExtensionTest extends TestCase
{
    public function testAnApplicationConfiguringNothingStillBuilds(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', '/srv/app');

        // As a debug kernel does: a warning stops the build.
        set_error_handler(static function (int $level, string $message, string $file, int $line): never {
            throw new ErrorException($message, 0, $level, $file, $line);
        });

        try {
            (new WexampleSymfonyWexExtension())->load([], $container);
        } finally {
            restore_error_handler();
        }

        $this->assertNull($container->getParameter('wexample_symfony_wex.agent_server.url'));
        $this->assertNull($container->getParameter('wexample_symfony_wex.agent_server.token'));
    }

    public function testTheAgentServerConfiguredIsTheOneRead(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', '/srv/app');

        (new WexampleSymfonyWexExtension())->load([['agent_server' => ['url' => 'http://agents:7655', 'token' => 'secret']]], $container);

        $this->assertSame('http://agents:7655', $container->getParameter('wexample_symfony_wex.agent_server.url'));
        $this->assertSame('secret', $container->getParameter('wexample_symfony_wex.agent_server.token'));
    }
}
