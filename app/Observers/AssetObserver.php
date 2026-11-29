<?php

namespace App\Observers;

use App\Models\Asset;
use App\Services\Media\AssetLibraryService;
use DomainException;

class AssetObserver
{
    public function __construct(private readonly AssetLibraryService $assets) {}

    public function deleting(Asset $asset): void
    {
        $usage = $this->assets->usage($asset);

        if ($usage !== []) {
            throw new DomainException(
                'Aset media masih digunakan oleh '.$this->assets->usageLabel($usage).'. Lepaskan referensinya terlebih dahulu.'
            );
        }

        $this->assets->deleteFiles($asset);
    }
}
