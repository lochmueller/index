<?php

declare(strict_types=1);

namespace Lochmueller\Index\Indexing\Frontend;

use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Authentication\AbstractUserAuthentication;
use TYPO3\CMS\Core\Context\AspectInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class FrontendContextBuilder implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    protected bool $isCliRequest = false;
    private ?AbstractUserAuthentication $originalUser = null;

    /**
     * The scheduler logs in the CLI user, so the context reports a logged-in backend user. The frontend request
     * would then check page permissions of $GLOBALS['BE_USER'], which is null during the request.
     *
     * @var array<string, AspectInterface|null>
     */
    private array $originalAspects = [];

    public function __construct()
    {
        $this->isCliRequest = Environment::isCli();
    }

    public function executeInFrontendContext(callable $callback): mixed
    {
        $this->prepare();
        try {
            $result = $callback();
            $this->restore();
            return $result;
        } catch (\Throwable $exception) {
            $this->restore();
            $this->logger?->error($exception->getMessage(), ['exception' => $exception]);
            throw $exception;
        }
    }

    private function prepare(): void
    {
        $this->originalUser = $GLOBALS['BE_USER'] ?? null;
        $this->initializeEnvironmentForNonCliCall(false);

        $GLOBALS['BE_USER'] = null;
        unset($GLOBALS['TSFE']);

        $context = GeneralUtility::makeInstance(Context::class);
        foreach (['backend.user', 'frontend.preview'] as $name) {
            $this->originalAspects[$name] = $context->hasAspect($name) ? $context->getAspect($name) : null;
        }
        $context->setAspect('backend.user', new UserAspect(null));
        $context->unsetAspect('frontend.preview');
    }

    private function restore(): void
    {
        $GLOBALS['BE_USER'] = $this->originalUser;
        unset($GLOBALS['TSFE']);

        $context = GeneralUtility::makeInstance(Context::class);
        foreach ($this->originalAspects as $name => $aspect) {
            if ($aspect === null) {
                $context->unsetAspect($name);
            } else {
                $context->setAspect($name, $aspect);
            }
        }
        $this->originalAspects = [];
        $this->initializeEnvironmentForNonCliCall($this->isCliRequest);
    }

    private function initializeEnvironmentForNonCliCall(bool $cli): void
    {
        Environment::initialize(
            Environment::getContext(),
            $cli,
            Environment::isComposerMode(),
            Environment::getProjectPath(),
            Environment::getPublicPath(),
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getPublicPath() . '/index.php',
            Environment::isWindows() ? 'WINDOWS' : 'UNIX',
        );
    }
}
