<?php

declare(strict_types=1);

namespace Filecheck\Service;

final class OrdersService extends AbstractService
{
    /**
     * `POST /orders/{id}` — attach/refresh order data on the tenant's jobs.
     *
     * @param array<string, mixed> $params
     * @return array<mixed> `{ success, affectedJobIds }`
     */
    public function create(string $orderId, array $params): array
    {
        $result = $this->requestor->json('POST', '/orders/' . rawurlencode($orderId), [], $params, false);

        return $result['data'];
    }
}
