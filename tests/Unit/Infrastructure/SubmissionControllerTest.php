<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Tests\Unit\Infrastructure;

use Eekes\Sulu\FormBuilderBundle\Application\Integration\IntegrationRegistry;
use Eekes\Sulu\FormBuilderBundle\Application\Upload\UploadStorageInterface;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Submission;
use Eekes\Sulu\FormBuilderBundle\Domain\Repository\IntegrationRunRepository;
use Eekes\Sulu\FormBuilderBundle\Domain\Repository\SubmissionRepository;
use Eekes\Sulu\FormBuilderBundle\Infrastructure\Sulu\Admin\IntegrationRunPresenter;
use Eekes\Sulu\FormBuilderBundle\Infrastructure\Sulu\Admin\SubmissionPresenter;
use Eekes\Sulu\FormBuilderBundle\Infrastructure\Sulu\Controller\SubmissionController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * Moving a submission to spam takes editing the form - Sulu checks that for the POST - and
 * editing spam, which the controller checks itself.
 */
#[CoversClass(SubmissionController::class)]
final class SubmissionControllerTest extends TestCase
{
    public function testMovingToSpamTakesThePermissionToEditSpam(): void
    {
        $securityChecker = $this->createMock(SecurityCheckerInterface::class);
        $securityChecker->expects(self::once())
            ->method('hasPermission')
            ->with(Submission::SPAM_SECURITY_CONTEXT, PermissionTypes::EDIT)
            ->willReturn(false);

        $submissions = $this->createMock(SubmissionRepository::class);
        $submissions->expects(self::never())->method('findById');

        $controller = new SubmissionController(
            $submissions,
            $this->createStub(UploadStorageInterface::class),
            $this->createStub(IntegrationRunRepository::class),
            new IntegrationRunPresenter(new IntegrationRegistry(new ServiceLocator([]), [], []), new IdentityTranslator()),
            new SubmissionPresenter(new IdentityTranslator()),
            securityChecker: $securityChecker,
        );

        $this->expectException(AccessDeniedHttpException::class);

        $controller->postTrigger(1, new Request(['action' => 'spam']));
    }
}
