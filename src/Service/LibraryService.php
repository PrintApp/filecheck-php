<?php

declare(strict_types=1);

namespace Filecheck\Service;

use Filecheck\Http\Requestor;

/**
 * Generic read-only resource for workflows / connectors / rules / profiles /
 * optimize presets. Envelope keys differ per resource (and are not always
 * the path name — optimize-presets uses `presets`).
 */
final class LibraryService extends AbstractService
{
    public function __construct(
        Requestor $requestor,
        private readonly string $path,
        private readonly string $listKey,
        private readonly string $itemKey,
    ) {
        parent::__construct($requestor);
    }

    /**
     * @return array<array<mixed>>
     */
    public function all(): array
    {
        $result = $this->requestor->json('GET', $this->path);
        $items = $result['data'][$this->listKey] ?? [];

        return \is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }

    /**
     * @return array<mixed>
     */
    public function get(string $id): array
    {
        $result = $this->requestor->json('GET', $this->path . '/' . rawurlencode($id));
        $item = $result['data'][$this->itemKey] ?? null;

        return \is_array($item) ? $item : [];
    }
}
