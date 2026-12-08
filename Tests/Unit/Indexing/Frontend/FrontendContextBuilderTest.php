<?php

declare(strict_types=1);

namespace Lochmueller\Index\Tests\Unit\Indexing\Frontend;

use Lochmueller\Index\Indexing\Frontend\FrontendContextBuilder;
use Lochmueller\Index\Tests\Unit\AbstractTest;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Frontend\Aspect\PreviewAspect;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class FrontendContextBuilderTest extends AbstractTest
{
    protected bool $resetSingletonInstances = true;

    public function testExecuteInFrontendContextReturnsCallbackResult(): void
    {
        $subject = new FrontendContextBuilder();

        $result = $subject->executeInFrontendContext(fn() => 'test-result');

        self::assertSame('test-result', $result);
    }

    public function testExecuteInFrontendContextRethrowsException(): void
    {
        $subject = new FrontendContextBuilder();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Test exception');

        $subject->executeInFrontendContext(function (): void {
            throw new \RuntimeException('Test exception');
        });
    }

    public function testExecuteInFrontendContextRestoresStateAfterException(): void
    {
        $subject = new FrontendContextBuilder();
        $originalBeUser = $GLOBALS['BE_USER'] ?? null;

        try {
            $subject->executeInFrontendContext(function (): void {
                throw new \RuntimeException('Test');
            });
        } catch (\RuntimeException) {
            // Expected
        }

        self::assertSame($originalBeUser, $GLOBALS['BE_USER'] ?? null);
    }

    public function testExecuteInFrontendContextRestoresStateAfterError(): void
    {
        $subject = new FrontendContextBuilder();
        $originalBeUser = $GLOBALS['BE_USER'] ?? null;

        try {
            $subject->executeInFrontendContext(function (): void {
                throw new \Error('Test');
            });
        } catch (\Error) {
            // Expected
        }

        self::assertSame($originalBeUser, $GLOBALS['BE_USER'] ?? null);
    }

    public function testExecuteInFrontendContextHidesLoggedInBackendUserFromContext(): void
    {
        // The scheduler logs in the CLI user before it runs a task such as messenger:consume
        $context = GeneralUtility::makeInstance(Context::class);
        $backendUser = $this->createStub(BackendUserAuthentication::class);
        $backendUser->user = ['uid' => 1, 'username' => '_cli_', 'admin' => 1];
        $loggedIn = new UserAspect($backendUser);
        $context->setAspect('backend.user', $loggedIn);
        $context->setAspect('frontend.preview', new PreviewAspect(true));

        $subject = new FrontendContextBuilder();
        $inside = $subject->executeInFrontendContext(fn(): array => [
            $context->getPropertyFromAspect('backend.user', 'isLoggedIn', false),
            $context->hasAspect('frontend.preview') ? $context->getPropertyFromAspect('frontend.preview', 'isPreview', false) : false,
        ]);

        self::assertSame([false, false], $inside);
        self::assertSame($loggedIn, $context->getAspect('backend.user'));
        self::assertTrue($context->getPropertyFromAspect('frontend.preview', 'isPreview'));
    }
}
