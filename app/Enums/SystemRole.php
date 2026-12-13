<?php

namespace App\Enums;

enum SystemRole: string
{
    case SuperAdmin = 'super_admin';
    case StoreManager = 'store_manager';
    case OrderFulfillment = 'order_fulfillment';
    case Finance = 'finance';
    case CatalogInventory = 'catalog_inventory';
    case ContentMarketing = 'content_marketing';
    case CustomerSupport = 'customer_support';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::StoreManager => 'Store Manager',
            self::OrderFulfillment => 'Operasional & Pengiriman',
            self::Finance => 'Keuangan (Finance)',
            self::CatalogInventory => 'Katalog & Gudang',
            self::ContentMarketing => 'Konten & Marketing',
            self::CustomerSupport => 'Layanan Pelanggan (CS)',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Akses penuh ke seluruh sistem, termasuk pengaturan RBAC, pengguna, dan audit aktivitas.',
            self::StoreManager => 'Mengelola seluruh operasional toko, penjualan, katalog, stok, konten, dan laporan tanpa mengubah konfigurasi RBAC.',
            self::OrderFulfillment => 'Memproses pesanan terbayar, menginput nomor resi pengiriman, menyelesaikan pengiriman, dan memantau stok.',
            self::Finance => 'Memverifikasi bukti transfer, menolak bukti tidak valid, menandai refund, melihat omzet, dan mengekspor laporan pesanan.',
            self::CatalogInventory => 'Mengelola produk, varian, koleksi, color swatch, restock/stock opname, dan kartu mutasi stok.',
            self::ContentMarketing => 'Mengelola promosi & kupon, flash sale, artikel blog, halaman statis, banner homepage, dan newsletter.',
            self::CustomerSupport => 'Memantau status pesanan pelanggan, melihat katalog/stok, dan memoderasi ulasan produk.',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::SuperAdmin => 'danger',
            self::StoreManager => 'warning',
            self::Finance => 'success',
            self::OrderFulfillment => 'primary',
            self::CatalogInventory => 'info',
            self::ContentMarketing => 'gray',
            self::CustomerSupport => 'gray',
        };
    }

    public function isProtected(): bool
    {
        return $this === self::SuperAdmin;
    }

    /**
     * @return list<PermissionName>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::SuperAdmin => PermissionName::cases(),

            self::StoreManager => [
                PermissionName::PanelAccess,
                PermissionName::DashboardViewRevenue,
                PermissionName::DashboardViewOperations,
                PermissionName::ActivityLogView,

                PermissionName::OrdersView,
                PermissionName::OrdersUpdate,
                PermissionName::OrdersVerifyPayment,
                PermissionName::OrdersRejectReceipt,
                PermissionName::OrdersProcess,
                PermissionName::OrdersShip,
                PermissionName::OrdersDeliver,
                PermissionName::OrdersCancel,
                PermissionName::OrdersRefund,
                PermissionName::OrdersExport,

                PermissionName::PromotionsView,
                PermissionName::PromotionsCreate,
                PermissionName::PromotionsUpdate,
                PermissionName::PromotionsDelete,

                PermissionName::ProductsView,
                PermissionName::ProductsCreate,
                PermissionName::ProductsUpdate,
                PermissionName::ProductsDelete,
                PermissionName::ProductsExport,
                PermissionName::ProductsImport,

                PermissionName::CollectionsView,
                PermissionName::CollectionsCreate,
                PermissionName::CollectionsUpdate,
                PermissionName::CollectionsDelete,

                PermissionName::ColorSwatchesView,
                PermissionName::ColorSwatchesCreate,
                PermissionName::ColorSwatchesUpdate,
                PermissionName::ColorSwatchesDelete,
                PermissionName::FacetsView,
                PermissionName::FacetsCreate,
                PermissionName::FacetsUpdate,
                PermissionName::FacetsDelete,
                PermissionName::SizeGuidesView,
                PermissionName::SizeGuidesCreate,
                PermissionName::SizeGuidesUpdate,
                PermissionName::SizeGuidesDelete,
                PermissionName::MediaAssetsView,
                PermissionName::MediaAssetsCreate,
                PermissionName::MediaAssetsUpdate,
                PermissionName::MediaAssetsDelete,

                PermissionName::InventoryView,
                PermissionName::InventoryAdjust,
                PermissionName::StockMovementsView,

                PermissionName::ReviewsView,
                PermissionName::ReviewsCreate,
                PermissionName::ReviewsUpdate,
                PermissionName::ReviewsModerate,
                PermissionName::ReviewsDelete,

                PermissionName::NewsletterView,
                PermissionName::NewsletterCreate,
                PermissionName::NewsletterUpdate,
                PermissionName::NewsletterDelete,

                PermissionName::ArticlesView,
                PermissionName::ArticlesCreate,
                PermissionName::ArticlesUpdate,
                PermissionName::ArticlesDelete,

                PermissionName::PagesView,
                PermissionName::PagesCreate,
                PermissionName::PagesUpdate,
                PermissionName::PagesDelete,

                PermissionName::HeroBannersView,
                PermissionName::HeroBannersCreate,
                PermissionName::HeroBannersUpdate,
                PermissionName::HeroBannersDelete,

                PermissionName::PromoBannersView,
                PermissionName::PromoBannersCreate,
                PermissionName::PromoBannersUpdate,
                PermissionName::PromoBannersDelete,

                PermissionName::PopupBannersView,
                PermissionName::PopupBannersCreate,
                PermissionName::PopupBannersUpdate,
                PermissionName::PopupBannersDelete,

                PermissionName::FeaturedCollectionsView,
                PermissionName::FeaturedCollectionsCreate,
                PermissionName::FeaturedCollectionsUpdate,
                PermissionName::FeaturedCollectionsDelete,

                PermissionName::SettingsView,
                PermissionName::ShippingView,
                PermissionName::ShippingUpdate,
                PermissionName::CustomersView,
                PermissionName::UsersView,
            ],

            self::OrderFulfillment => [
                PermissionName::PanelAccess,
                PermissionName::DashboardViewOperations,
                PermissionName::OrdersView,
                PermissionName::OrdersUpdate,
                PermissionName::OrdersProcess,
                PermissionName::OrdersShip,
                PermissionName::OrdersDeliver,
                PermissionName::OrdersExport,
                PermissionName::ProductsView,
                PermissionName::InventoryView,
                PermissionName::StockMovementsView,
                PermissionName::ShippingView,
            ],

            self::Finance => [
                PermissionName::PanelAccess,
                PermissionName::DashboardViewRevenue,
                PermissionName::DashboardViewOperations,
                PermissionName::OrdersView,
                PermissionName::OrdersVerifyPayment,
                PermissionName::OrdersRejectReceipt,
                PermissionName::OrdersCancel,
                PermissionName::OrdersRefund,
                PermissionName::OrdersExport,
                PermissionName::PromotionsView,
            ],

            self::CatalogInventory => [
                PermissionName::PanelAccess,
                PermissionName::DashboardViewOperations,
                PermissionName::ProductsView,
                PermissionName::ProductsCreate,
                PermissionName::ProductsUpdate,
                PermissionName::ProductsDelete,
                PermissionName::ProductsExport,
                PermissionName::ProductsImport,
                PermissionName::CollectionsView,
                PermissionName::CollectionsCreate,
                PermissionName::CollectionsUpdate,
                PermissionName::CollectionsDelete,
                PermissionName::ColorSwatchesView,
                PermissionName::ColorSwatchesCreate,
                PermissionName::ColorSwatchesUpdate,
                PermissionName::ColorSwatchesDelete,
                PermissionName::FacetsView,
                PermissionName::FacetsCreate,
                PermissionName::FacetsUpdate,
                PermissionName::FacetsDelete,
                PermissionName::SizeGuidesView,
                PermissionName::SizeGuidesCreate,
                PermissionName::SizeGuidesUpdate,
                PermissionName::SizeGuidesDelete,
                PermissionName::InventoryView,
                PermissionName::InventoryAdjust,
                PermissionName::StockMovementsView,
            ],

            self::ContentMarketing => [
                PermissionName::PanelAccess,
                PermissionName::PromotionsView,
                PermissionName::PromotionsCreate,
                PermissionName::PromotionsUpdate,
                PermissionName::PromotionsDelete,
                PermissionName::ArticlesView,
                PermissionName::ArticlesCreate,
                PermissionName::ArticlesUpdate,
                PermissionName::ArticlesDelete,
                PermissionName::PagesView,
                PermissionName::PagesCreate,
                PermissionName::PagesUpdate,
                PermissionName::PagesDelete,
                PermissionName::HeroBannersView,
                PermissionName::HeroBannersCreate,
                PermissionName::HeroBannersUpdate,
                PermissionName::HeroBannersDelete,
                PermissionName::PromoBannersView,
                PermissionName::PromoBannersCreate,
                PermissionName::PromoBannersUpdate,
                PermissionName::PromoBannersDelete,
                PermissionName::PopupBannersView,
                PermissionName::PopupBannersCreate,
                PermissionName::PopupBannersUpdate,
                PermissionName::PopupBannersDelete,
                PermissionName::FeaturedCollectionsView,
                PermissionName::FeaturedCollectionsCreate,
                PermissionName::FeaturedCollectionsUpdate,
                PermissionName::FeaturedCollectionsDelete,
                PermissionName::MediaAssetsView,
                PermissionName::MediaAssetsCreate,
                PermissionName::MediaAssetsUpdate,
                PermissionName::MediaAssetsDelete,
                PermissionName::NewsletterView,
                PermissionName::NewsletterCreate,
                PermissionName::NewsletterUpdate,
                PermissionName::NewsletterDelete,
            ],

            self::CustomerSupport => [
                PermissionName::PanelAccess,
                PermissionName::DashboardViewOperations,
                PermissionName::OrdersView,
                PermissionName::ProductsView,
                PermissionName::InventoryView,
                PermissionName::ReviewsView,
                PermissionName::ReviewsModerate,
                PermissionName::ReviewsUpdate,
                PermissionName::NewsletterView,
                PermissionName::CustomersView,
            ],
        };
    }

    /**
     * @return list<string>
     */
    public function defaultPermissionValues(): array
    {
        return array_map(
            static fn (PermissionName $permission): string => $permission->value,
            $this->defaultPermissions(),
        );
    }
}
