<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\Dashboard\ChartDataService;
use App\Service\Dashboard\KpiService;
use App\Service\Dashboard\RecentActivityService;
use App\Service\Dashboard\ReportingCurrencyConverter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/dashboard')]
final class DashboardController extends AbstractController
{
    public function __construct(
        private readonly KpiService $kpis,
        private readonly ChartDataService $charts,
        private readonly RecentActivityService $activity,
    ) {
    }

    #[Route('', name: 'api_dashboard_overview', methods: ['GET'])]
    public function overview(): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $now = new \DateTimeImmutable();
        $asOf = $now->setTime(0, 0);

        return new JsonResponse([
            'asOf' => $now->format(DATE_ATOM),
            'currency' => ReportingCurrencyConverter::REPORTING_CURRENCY,
            'kpis' => $this->kpis->getKpis($asOf),
            'charts' => $this->charts->getCharts((int) $now->format('Y'), $asOf),
            'recentActivity' => $this->activity->recent(8, $asOf),
        ]);
    }
}
