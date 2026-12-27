<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\Currency\ExchangeRateService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class ExchangeRateController extends AbstractController
{
    public function __construct(
        private readonly ExchangeRateService $rates,
    ) {
    }

    #[Route('/api/exchange-rates', name: 'api_exchange_rates', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse($this->rates->getRates());
    }
}
