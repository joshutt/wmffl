<?php

namespace App\Tests\Controller;

use App\Controller\Admin\AdminDraftPositionController;
use App\Controller\DraftPositionController;
use App\Service\AuthenticationService;
use App\Service\DraftPositionService;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[AllowMockObjectsWithoutExpectations]
class DraftPositionControllerTest extends TestCase
{
    // ---- public page ----

    public function testShowsTheDraftSeasonsBoard(): void
    {
        $service = $this->createStub(DraftPositionService::class);
        $service->method('getDraftSeason')->willReturn(2027);
        $service->method('hasOptions')->willReturn(true);
        $service->method('getBoard')->willReturn([['name' => 'Norsemen', 'label' => '1st']]);

        $controller = $this->publicController($service);
        $controller->index();

        $this->assertSame('transactions/draftpositions.html.twig', $controller->renderedView);
        $this->assertSame(2027, $controller->renderedParams['season']);
        $this->assertCount(1, $controller->renderedParams['board']);
    }

    public function testEmptyBoardWhenNothingIsPostedYet(): void
    {
        $service = $this->createMock(DraftPositionService::class);
        $service->method('getDraftSeason')->willReturn(2027);
        $service->method('hasOptions')->willReturn(false);
        $service->expects($this->never())->method('getBoard');

        $controller = $this->publicController($service);
        $controller->index();

        $this->assertSame([], $controller->renderedParams['board']);
    }

    // ---- admin ----

    public function testAdminRequiresTheCommissioner(): void
    {
        $service = $this->createMock(DraftPositionService::class);
        $service->expects($this->never())->method('addOption');

        $response = $this->adminController($service, commish: false)->add(new Request(request: ['teamid' => 2, 'positions' => [1]]));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/', $response->getTargetUrl());
    }

    public function testAdminAddsEachSelectedPositionForTheDraftSeason(): void
    {
        $service = $this->createMock(DraftPositionService::class);
        $service->method('getDraftSeason')->willReturn(2027);
        $service->expects($this->exactly(2))->method('addOption')
            ->willReturnCallback(function (int $season, int $teamId, int $position) {
                $this->assertSame([2027, 2], [$season, $teamId]);
                return true;
            });

        $controller = $this->adminController($service);
        $controller->add(new Request(request: ['teamid' => '2', 'positions' => ['1', '2'], '_token' => 't']));

        $this->assertSame(['success', '2 positions added'], $controller->flash);
    }

    public function testAdminReportsAnInvalidPosition(): void
    {
        $service = $this->createStub(DraftPositionService::class);
        $service->method('getDraftSeason')->willReturn(2027);
        $service->method('addOption')->willThrowException(new \InvalidArgumentException('Position must be between 1 and 12'));

        $controller = $this->adminController($service);
        $controller->add(new Request(request: ['teamid' => '2', 'positions' => ['13'], '_token' => 't']));

        $this->assertSame(['error', 'Position must be between 1 and 12'], $controller->flash);
    }

    public function testAdminRemovesOneOption(): void
    {
        $service = $this->createMock(DraftPositionService::class);
        $service->method('getDraftSeason')->willReturn(2027);
        $service->expects($this->once())->method('removeOption')->with(2027, 6, 3);

        $this->adminController($service)->remove(new Request(request: ['teamid' => '6', 'position' => '3', '_token' => 't']));
    }

    private function publicController(DraftPositionService $service): DraftPositionController
    {
        return new class($service) extends DraftPositionController {
            public ?string $renderedView = null;
            public ?array $renderedParams = null;

            protected function render(string $view, array $parameters = [], ?Response $response = null): Response
            {
                $this->renderedView = $view;
                $this->renderedParams = $parameters;
                return new Response();
            }
        };
    }

    private function adminController(DraftPositionService $service, bool $commish = true): AdminDraftPositionController
    {
        $auth = $this->createStub(AuthenticationService::class);
        $auth->method('isCommissioner')->willReturn($commish);

        return new class($service, $auth) extends AdminDraftPositionController {
            public ?array $flash = null;

            protected function isCsrfTokenValid(string $id, ?string $token): bool
            {
                return true;
            }

            protected function addFlash(string $type, mixed $message): void
            {
                $this->flash = [$type, $message];
            }

            protected function redirectToRoute(string $route, array $parameters = [], int $status = 302): RedirectResponse
            {
                return new RedirectResponse('/admin/draftpositions');
            }
        };
    }
}
