<?php

declare(strict_types=1);

namespace Wexample\SymfonyWex\Tests\Unit\Form;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyWex\Entity\App;
use Wexample\SymfonyWex\Entity\Process;
use Wexample\SymfonyWex\Entity\Selection;
use Wexample\SymfonyWex\Form\ProcessForm;
use Wexample\SymfonyWex\Repository\ProcessTypeRepository;
use Wexample\SymfonyWex\Repository\SelectionRepository;

class ProcessFormTest extends TestCase
{
    public function testTwoSelectionsTitledAlikeAreBothOffered(): void
    {
        $app = new App('/srv/app');
        $first = $this->selection('Sources');
        $second = $this->selection('Sources');
        $untitled = $this->selection(null);
        $alsoUntitled = $this->selection(null);

        $process = (new Process('/srv/app/.wex/data/process/'.Uuid::v4()->toRfc4122().'.json'))
            ->setApp($app)
            ->setSelection($first);

        $selections = $this->createStub(SelectionRepository::class);
        $selections->method('findByApp')->willReturn([$first, $second, $untitled, $alsoUntitled]);

        // The one the process runs on is among them: left out, the field
        // would show another, and saving would point the process at it.
        $this->assertSame(
            [$first, $second, $untitled, $alsoUntitled],
            array_values($this->fieldsAddedFor($process, $selections)['selection']['choices'])
        );
    }

    private function selection(?string $title): Selection
    {
        return (new Selection('/srv/app/.wex/data/selection/'.Uuid::v4()->toRfc4122().'.json'))->setTitle($title);
    }

    /**
     * The fields the form adds once it knows its process, with their options.
     *
     * @return array<string, array<string, mixed>>
     */
    private function fieldsAddedFor(
        Process $process,
        SelectionRepository $selections,
    ): array {
        $types = $this->createStub(ProcessTypeRepository::class);
        $types->method('findAllByName')->willReturn([]);

        $listener = null;
        $builder = $this->createStub(FormBuilderInterface::class);
        $builder->method('add')->willReturnSelf();
        $builder->method('addEventListener')->willReturnCallback(
            function (string $eventName, callable $callback) use (&$listener, $builder): FormBuilderInterface {
                $listener = $callback;

                return $builder;
            }
        );

        (new ProcessForm($selections, $types))->buildForm($builder, []);

        $fields = [];
        $form = $this->createStub(FormInterface::class);
        $form->method('add')->willReturnCallback(
            function (string $name, ?string $type, array $options) use (&$fields, $form): FormInterface {
                $fields[$name] = $options;

                return $form;
            }
        );

        $listener(new FormEvent($form, $process));

        return $fields;
    }
}
