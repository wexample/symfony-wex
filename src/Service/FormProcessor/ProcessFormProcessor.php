<?php

namespace Wexample\SymfonyWex\Service\FormProcessor;

use JsonException;
use RuntimeException;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Wexample\SymfonyForms\Service\FormProcessor\AbstractFormProcessor;
use Wexample\SymfonyHelpers\Helper\RoleHelper;
use Wexample\SymfonyWex\Entity\Process;
use Wexample\SymfonyWex\Interface\AutoCommitSettingsInterface;
use Wexample\SymfonyWex\Service\AgentServerClient;
use Wexample\SymfonyWex\Service\ProcessRecordProjector;

/**
 * Saves a process where a process is saved: the record file it was read from,
 * inside the app it belongs to.
 *
 * Persisting the row instead would save nothing — it holds what the last read
 * of that file said, and the next one overwrites it. So wex writes the file
 * first — and commits it when auto commit is on — and the row is read back
 * from it rather than kept.
 */
class ProcessFormProcessor extends AbstractFormProcessor
{
    public function __construct(
        FormFactoryInterface $formFactory,
        RequestStack $requestStack,
        UrlGeneratorInterface $urlGenerator,
        private readonly AgentServerClient $agentServer,
        private readonly AutoCommitSettingsInterface $settings,
        private readonly ProcessRecordProjector $projector,
    ) {
        parent::__construct($formFactory, $requestStack, $urlGenerator);
    }

    public function onValid(FormInterface $form): void
    {
        /** @var Process $process */
        $process = $form->getData();
        $app = $process->getApp() ?? throw new RuntimeException('The process belongs to no mounted app.');

        // Written and, when auto commit is on, committed by wex itself.
        $this->agentServer->command(
            'process::process/update',
            $app->getPath(),
            array_filter([
                'id' => $process->getId()->toRfc4122(),
                'title' => $process->getTitle(),
                'type' => $process->getType(),
                'selection' => $process->getSelection()?->getId()->toRfc4122(),
                // The form edits JSON text; the record holds the values it stands for.
                'options' => $this->options($process),
                'severity' => $process->getSeverity(),
            ], static fn (?string $value): bool => null !== $value),
            $this->settings->autoCommit(),
            $this->settings->commitAuthor($app),
        );

        $this->projector->projectOne($process);

        $this->setSuccessAction(['type' => self::ACTION_DEFAULT]);
        $this->setNotification('@form::success.message');
    }

    /**
     * The options as wex is told them: the values the text stands for, a
     * mapping first of all.
     *
     * Read as objects and not as arrays, where a mapping and a list are one
     * thing once empty: `{"env": {}}` would leave as `{"env": []}`.
     */
    private function options(Process $process): string
    {
        try {
            $values = json_decode($process->getOptions(), flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            // No text, or one that is no JSON: no options, as the entity reads it.
            $values = null;
        }

        return json_encode(is_object($values) ? $values : (object) (array) $values, JSON_THROW_ON_ERROR);
    }

    // Open to whoever reached the page: the apps it edits have no owner, and
    // who may reach it is the application's to decide, not this form's.
    public function getRequiredRoles(): array
    {
        return [RoleHelper::PUBLIC_ACCESS];
    }
}
