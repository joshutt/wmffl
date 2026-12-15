<?php

namespace App\Tests\Controller;

use App\Controller\LegacyHistoryRedirectController;
use App\Controller\ProtectionCostController;
use App\Service\ProtectionCostService;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Routing\AttributeRouteControllerLoader;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

#[AllowMockObjectsWithoutExpectations]
class ProtectionCostControllerTest extends TestCase
{
    public function testRendersTheSeasonPage(): void
    {
        $service = $this->createMock(ProtectionCostService::class);
        $service->method('isAvailable')->with(2026)->willReturn(true);
        $service->method('getPage')->with(2026)->willReturn(['season' => 2026, 'columns' => [[], []]]);

        $controller = $this->makeController($service);
        $controller->index(2026);

        $this->assertSame('history/protectioncost.html.twig', $controller->renderedView);
        $this->assertSame(2026, $controller->renderedParams['season']);
    }

    public function testSeasonWithoutCosts404s(): void
    {
        $service = $this->createStub(ProtectionCostService::class);
        $service->method('isAvailable')->willReturn(false);

        $this->expectException(NotFoundHttpException::class);
        $this->makeController($service)->index(2050);
    }

    // ---- routing ----

    public function testCanonicalRouteCarriesTheSeason(): void
    {
        $match = $this->matcher()->match('/history/2026Season/protectioncost');

        $this->assertSame('history_protection_cost', $match['_route']);
        $this->assertSame('2026', $match['season']);
    }

    public function testFrozen2002PageIsLeftToTheLegacyBridge(): void
    {
        foreach (['/history/2002Season/protectioncost', '/history/2002Season/protectioncost.php'] as $url) {
            try {
                $this->matcher()->match($url);
                $this->fail("{$url} should not match a Symfony route");
            } catch (ResourceNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDotPhpFormRedirectsToTheSameSeason(): void
    {
        $match = $this->matcher()->match('/history/2017Season/protectioncost.php');

        $this->assertSame('legacy_history_protection_cost_php', $match['_route']);
        $this->assertSame('2017', $match['season']);
    }

    /**
     * Every season-suffixed legacy filename, and the season it showed.
     */
    public static function namedLegacyFiles(): array
    {
        return [
            ['/history/2002Season/protectioncost2003.php', '2003'],
            ['/history/2003Season/protectioncost2003.php', '2003'],
            ['/history/2003Season/protectioncost2004.php', '2004'],
            ['/history/2004Season/protectioncost2005.php', '2005'],
            ['/history/2005Season/protectioncost2006.php', '2006'],
            ['/history/2006Season/protectioncost2006.php', '2006'],
            ['/history/2006Season/protectioncost2007.php', '2007'],
            ['/history/2008Season/protectioncost09.php', '09'],
            ['/history/2009Season/protectioncost10.php', '10'],
            ['/history/2009Season/protectioncost10', '10'],
        ];
    }

    #[DataProvider('namedLegacyFiles')]
    public function testNamedLegacyFilesMatchTheRedirect(string $url, string $target): void
    {
        $match = $this->matcher()->match($url);

        $this->assertStringStartsWith('legacy_history_protection_cost_named', $match['_route']);
        $this->assertSame($target, $match['target']);
    }

    public function testNamedRedirectExpandsTwoDigitSeasons(): void
    {
        $controller = new class extends LegacyHistoryRedirectController {
            public array $redirectedTo = [];

            protected function redirectToRoute(string $route, array $parameters = [], int $status = 302): \Symfony\Component\HttpFoundation\RedirectResponse
            {
                $this->redirectedTo = [$route, $parameters, $status];
                return new \Symfony\Component\HttpFoundation\RedirectResponse('/');
            }
        };

        $controller->protectionCostNamed('09');
        $this->assertSame(['history_protection_cost', ['season' => 2009], 301], $controller->redirectedTo);

        $controller->protectionCostNamed('2006');
        $this->assertSame(['history_protection_cost', ['season' => 2006], 301], $controller->redirectedTo);
    }

    private function matcher(): UrlMatcher
    {
        $loader = new AttributeRouteControllerLoader();
        $routes = new RouteCollection();
        $routes->addCollection($loader->load(ProtectionCostController::class));
        $routes->addCollection($loader->load(LegacyHistoryRedirectController::class));

        return new UrlMatcher($routes, new RequestContext());
    }

    private function makeController(ProtectionCostService $service): ProtectionCostController
    {
        return new class($service) extends ProtectionCostController {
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
}
