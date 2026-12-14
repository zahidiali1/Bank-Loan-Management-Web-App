<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Returns every API exception in the documented shape:
 *
 *     {"message": "...", "errors": {"field": ["..."]}}
 */
final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => ['onKernelException', 10],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();

        if (!$this->isApiRequest($request) || null !== $event->getResponse()) {
            return;
        }

        $exception = $event->getThrowable();

        if ($exception instanceof ValidationFailedException) {
            $event->setResponse($this->validationResponse($exception->getViolations()));

            return;
        }

        if ($exception instanceof AuthenticationException) {
            $event->setResponse($this->errorResponse('Authentication required.', 401));

            return;
        }

        if ($exception instanceof AccessDeniedException) {
            $event->setResponse($this->errorResponse('You are not allowed to perform this action.', 403));

            return;
        }

        if ($exception instanceof HttpExceptionInterface) {
            $message = '' !== $exception->getMessage()
                ? $exception->getMessage()
                : 'The request could not be processed.';

            $event->setResponse($this->errorResponse($message, $exception->getStatusCode(), $exception->getHeaders()));

            return;
        }

        $this->logger->error('Unhandled API exception: {message}', [
            'message' => $exception->getMessage(),
            'exception' => $exception,
        ]);

        $payload = $this->errorResponse('An unexpected error occurred.', 500);

        if ($this->debug) {
            $payload->setData($payload->getData() + [
                'debug' => [
                    'type' => $exception::class,
                    'message' => $exception->getMessage(),
                ],
            ]);
        }

        $event->setResponse($payload);
    }

    private function isApiRequest(Request $request): bool
    {
        return str_starts_with($request->getPathInfo(), '/api');
    }

    private function validationResponse(ConstraintViolationListInterface $violations): JsonResponse
    {
        $errors = [];

        foreach ($violations as $violation) {
            $path = '' !== $violation->getPropertyPath() ? $violation->getPropertyPath() : 'global';
            $errors[$path][] = $violation->getMessage();
        }

        return $this->errorResponse('Validation failed.', 422, [], $errors);
    }

    /**
     * @param array<string, string|string[]> $headers
     * @param array<string, string[]>        $errors
     */
    private function errorResponse(
        string $message,
        int $status,
        array $headers = [],
        array $errors = [],
    ): JsonResponse {
        return new JsonResponse(
            [
                'message' => $message,
                'errors' => [] !== $errors ? $errors : new \stdClass(),
            ],
            $status,
            $headers,
        );
    }
}
