<?php

declare(strict_types=1);

namespace Wexample\SymfonyWex\Tests\Unit\Service;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyWex\Entity\ProcessRun;
use Wexample\SymfonyWex\Repository\ProcessRepository;
use Wexample\SymfonyWex\Service\ProcessRunHydrator;
use Wexample\SymfonyWex\Service\ProcessRunRecordProjector;
use Wexample\SymfonyWex\Service\WorkdirDataReader;

class RecordProjectorTest extends TestCase
{
    public function testARowIsRebuiltFromItsFileAndWritten(): void
    {
        $dir = sys_get_temp_dir().'/'.uniqid('projector', true);
        mkdir($dir);
        $path = $dir.'/'.Uuid::v4()->toRfc4122().'.json';
        file_put_contents($path, WorkdirDataReader::encode([ProcessRunHydrator::KEY_STATE => 'done']));

        $run = new ProcessRun($path);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('persist')->with($run);
        $entityManager->expects($this->once())->method('flush');

        try {
            (new ProcessRunRecordProjector(
                new WorkdirDataReader(),
                new ProcessRunHydrator($this->createStub(ProcessRepository::class)),
                $entityManager,
            ))->projectOne($run);
        } finally {
            unlink($path);
            rmdir($dir);
        }

        $this->assertSame('done', $run->getState());
    }

    public function testARowWhoseRecordCannotBeReadIsLeftAsItWas(): void
    {
        // The record is not there: gone, or written where the board does not
        // read. The row says what the record said when it was last read.
        $path = sys_get_temp_dir().'/'.uniqid('projector', true).'/'.Uuid::v4()->toRfc4122().'.json';
        $run = (new ProcessRun($path))
            ->setState(ProcessRun::STATE_COMPLETE)
            ->setItemsDone(3);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->never())->method('flush');

        $refusal = null;

        try {
            (new ProcessRunRecordProjector(
                new WorkdirDataReader(),
                new ProcessRunHydrator($this->createStub(ProcessRepository::class)),
                $entityManager,
            ))->projectOne($run);
        } catch (RuntimeException $exception) {
            $refusal = $exception->getMessage();
        }

        $this->assertSame(ProcessRun::STATE_COMPLETE, $run->getState());
        $this->assertSame(3, $run->getItemsDone());
        $this->assertNotNull($refusal, 'A record that is not there was read as an empty one.');
        $this->assertStringContainsString($path, $refusal);
    }
}
