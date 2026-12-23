<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Export;

use Psr\Clock\ClockInterface;
use Stijnhau\AccountDataBundle\Exception\TooManyExportsException;
use Stijnhau\AccountDataBundle\Model\AccountDataUserInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** The export as a JSON file to download. */
final readonly class AccountDataDownload
{
    public function __construct(
        private AccountDataExporter $exporter,
        private ClockInterface $clock,
        private string $filename,
        private ?RateLimiterFactoryInterface $limiter = null,
    ) {
    }

    /**
     * @throws TooManyExportsException when the user is over the limit
     */
    public function response(AccountDataUserInterface $user): JsonResponse
    {
        if (false === $this->limiter?->create((string) $user->getId())->consume()->isAccepted()) {
            throw new TooManyExportsException();
        }

        $response = new JsonResponse();
        $response->setEncodingOptions(\JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR);
        $response->setData($this->exporter->export($user));
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            \sprintf('%s-%s.json', $this->filename, $this->clock->now()->format('Y-m-d')),
        ));
        // Personal data: never in a cache, the browser's own included.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
