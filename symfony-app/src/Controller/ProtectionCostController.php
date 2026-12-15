<?php

namespace App\Controller;

use App\Service\ProtectionCostService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Per-season protection costs, replacing the legacy
 * football/history/{year}Season/protectioncost*.php copies.
 *
 * {season} is the season the costs apply to. The requirement stops at
 * 2003 (ProtectionCostService::FIRST_SEASON) so 2002's frozen,
 * hand-typed page keeps falling through to the LegacyBridge — a matched
 * route that 404s would never reach it.
 */
class ProtectionCostController extends AbstractController
{
    public const SEASON_REQUIREMENT = '20(0[3-9]|[1-9]\d)';

    public function __construct(
        private readonly ProtectionCostService $protectionCosts
    ) {
    }

    #[Route('/history/{season}Season/protectioncost', name: 'history_protection_cost', requirements: ['season' => self::SEASON_REQUIREMENT])]
    public function index(int $season): Response
    {
        if (!$this->protectionCosts->isAvailable($season)) {
            throw $this->createNotFoundException();
        }

        return $this->render('history/protectioncost.html.twig', $this->protectionCosts->getPage($season));
    }
}
