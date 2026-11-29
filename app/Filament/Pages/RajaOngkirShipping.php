<?php

namespace App\Filament\Pages;

use App\Enums\PermissionName;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\RajaOngkirService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class RajaOngkirShipping extends Page
{
    protected string $view = 'filament.pages.raja-ongkir-shipping';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Pengiriman (RajaOngkir)';

    protected static ?string $title = 'Pengiriman & Pengaturan RajaOngkir';

    protected ?string $subheading = 'Kelola kurir aktif untuk halaman checkout dan uji tarif ongkir secara langsung.';

    protected static ?int $navigationSort = 2;

    /** @var array<int, string> */
    public array $selectedCouriers = [];

    public string $searchQuery = '';

    public int $destinationId = 0;

    public string $selectedDestinationLabel = '';

    public int $weightGrams = 1000;

    public bool $hasSearchedDestinations = false;

    public bool $hasCalculated = false;

    /** @var array<int, array<string, mixed>> */
    public array $destinations = [];

    /** @var array<int, array{id: string, courier_code: string, courier_name: string, service: string, description: string, cost: int, etd: string}> */
    public array $shippingOptions = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->hasPermission(PermissionName::ShippingView) || $user->hasPermission(PermissionName::ShippingUpdate));
    }

    public function canUpdateShipping(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasPermission(PermissionName::ShippingUpdate);
    }

    public function mount(): void
    {
        $this->selectedCouriers = app(RajaOngkirService::class)->activeCouriers();
    }

    public function hasApiKey(): bool
    {
        return trim((string) config('services.rajaongkir.api_key', '')) !== '';
    }

    public function getOriginId(): int
    {
        return (int) config('services.rajaongkir.origin_id', 6186);
    }

    /**
     * @return array<string, string>
     */
    public function getAvailableCouriers(): array
    {
        return RajaOngkirService::availableCouriers();
    }

    /**
     * @return array<int, string>
     */
    public function getEnabledCouriers(): array
    {
        return app(RajaOngkirService::class)->activeCouriers();
    }

    public function hasUnsavedCourierChanges(): bool
    {
        $current = RajaOngkirService::normalizeCouriers($this->selectedCouriers);
        $saved = $this->getEnabledCouriers();
        sort($current);
        sort($saved);

        return $current !== $saved;
    }

    public function toggleCourier(string $code): void
    {
        $normalizedCode = strtolower(trim($code));
        if (! array_key_exists($normalizedCode, RajaOngkirService::availableCouriers())) {
            return;
        }

        if (in_array($normalizedCode, $this->selectedCouriers, true)) {
            $this->selectedCouriers = array_values(array_filter(
                $this->selectedCouriers,
                static fn (string $item): bool => $item !== $normalizedCode,
            ));
        } else {
            $this->selectedCouriers = RajaOngkirService::normalizeCouriers([
                ...$this->selectedCouriers,
                $normalizedCode,
            ]);
        }
    }

    public function enableAllCouriers(): void
    {
        $this->selectedCouriers = array_keys(RajaOngkirService::availableCouriers());
    }

    public function disableAllCouriers(): void
    {
        $this->selectedCouriers = [];
    }

    public function resetCourierChanges(): void
    {
        $this->selectedCouriers = $this->getEnabledCouriers();
    }

    public function saveCouriers(): void
    {
        abort_unless($this->canUpdateShipping(), 403);

        $normalized = RajaOngkirService::normalizeCouriers($this->selectedCouriers);
        $this->selectedCouriers = $normalized;

        SiteSetting::current()->update([
            'rajaongkir_couriers' => $normalized,
        ]);

        if ($this->destinationId > 0) {
            $this->calculateShipping();
        }

        if ($normalized === []) {
            Notification::make()
                ->title('Semua kurir dinonaktifkan')
                ->body('Pelanggan tidak akan melihat pilihan ongkir di checkout sampai minimal 1 kurir diaktifkan.')
                ->warning()
                ->send();

            return;
        }

        Notification::make()
            ->title('Pengaturan kurir aktif disimpan')
            ->body(count($normalized).' kurir aktif untuk checkout & simulasi ongkir.')
            ->success()
            ->send();
    }

    public function searchDestinations(): void
    {
        $this->hasSearchedDestinations = true;
        $service = app(RajaOngkirService::class);
        $this->destinations = $service->searchDestinations($this->searchQuery, 10);

        if ($service->lastErrorCode() !== null) {
            Notification::make()
                ->title('Pencarian RajaOngkir Gagal')
                ->body((string) $service->lastErrorMessage())
                ->warning()
                ->send();
        }
    }

    public function selectDestination(int $id, string $label = ''): void
    {
        $this->destinationId = $id;
        $this->selectedDestinationLabel = $label;
        $this->calculateShipping();
    }

    public function calculateShipping(): void
    {
        $this->hasCalculated = true;

        if ($this->destinationId <= 0) {
            $this->shippingOptions = [];

            return;
        }

        $service = app(RajaOngkirService::class);
        $this->shippingOptions = $service->calculateAllCouriers(
            $this->destinationId,
            max(1, $this->weightGrams),
        );

        if ($service->lastErrorCode() !== null && $this->shippingOptions === []) {
            Notification::make()
                ->title('Cek Ongkir RajaOngkir Gagal')
                ->body((string) $service->lastErrorMessage())
                ->warning()
                ->send();
        }
    }
}
