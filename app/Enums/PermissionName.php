<?php

namespace App\Enums;

enum PermissionName: string
{
    // Panel, Dashboard & Monitoring
    case PanelAccess = 'panel.access';
    case DashboardViewRevenue = 'dashboard.view_revenue';
    case DashboardViewOperations = 'dashboard.view_operations';
    case ActivityLogView = 'activity_log.view';

    // Orders (Penjualan)
    case OrdersView = 'orders.view';
    case OrdersUpdate = 'orders.update';
    case OrdersVerifyPayment = 'orders.verify_payment';
    case OrdersRejectReceipt = 'orders.reject_receipt';
    case OrdersProcess = 'orders.process';
    case OrdersShip = 'orders.ship';
    case OrdersDeliver = 'orders.deliver';
    case OrdersCancel = 'orders.cancel';
    case OrdersRefund = 'orders.refund';
    case OrdersExport = 'orders.export';

    // Promotions
    case PromotionsView = 'promotions.view';
    case PromotionsCreate = 'promotions.create';
    case PromotionsUpdate = 'promotions.update';
    case PromotionsDelete = 'promotions.delete';

    // Catalog
    case ProductsView = 'products.view';
    case ProductsCreate = 'products.create';
    case ProductsUpdate = 'products.update';
    case ProductsDelete = 'products.delete';
    case ProductsExport = 'products.export';
    case ProductsImport = 'products.import';

    case CollectionsView = 'collections.view';
    case CollectionsCreate = 'collections.create';
    case CollectionsUpdate = 'collections.update';
    case CollectionsDelete = 'collections.delete';

    case ColorSwatchesView = 'color_swatches.view';
    case ColorSwatchesCreate = 'color_swatches.create';
    case ColorSwatchesUpdate = 'color_swatches.update';
    case ColorSwatchesDelete = 'color_swatches.delete';

    case FacetsView = 'facets.view';
    case FacetsCreate = 'facets.create';
    case FacetsUpdate = 'facets.update';
    case FacetsDelete = 'facets.delete';

    case SizeGuidesView = 'size_guides.view';
    case SizeGuidesCreate = 'size_guides.create';
    case SizeGuidesUpdate = 'size_guides.update';
    case SizeGuidesDelete = 'size_guides.delete';

    // Media Library (Aset Gambar & Dokumen)
    case MediaAssetsView = 'media_assets.view';
    case MediaAssetsCreate = 'media_assets.create';
    case MediaAssetsUpdate = 'media_assets.update';
    case MediaAssetsDelete = 'media_assets.delete';

    // Inventory & Stock Ledger
    case InventoryView = 'inventory.view';
    case InventoryAdjust = 'inventory.adjust';
    case StockMovementsView = 'stock_movements.view';

    // Customer Engagement
    case ReviewsView = 'reviews.view';
    case ReviewsCreate = 'reviews.create';
    case ReviewsUpdate = 'reviews.update';
    case ReviewsModerate = 'reviews.moderate';
    case ReviewsDelete = 'reviews.delete';

    case CustomersView = 'customers.view';

    case NewsletterView = 'newsletter.view';
    case NewsletterCreate = 'newsletter.create';
    case NewsletterUpdate = 'newsletter.update';
    case NewsletterDelete = 'newsletter.delete';

    // CMS & Banners
    case ArticlesView = 'articles.view';
    case ArticlesCreate = 'articles.create';
    case ArticlesUpdate = 'articles.update';
    case ArticlesDelete = 'articles.delete';

    case PagesView = 'pages.view';
    case PagesCreate = 'pages.create';
    case PagesUpdate = 'pages.update';
    case PagesDelete = 'pages.delete';

    case HeroBannersView = 'hero_banners.view';
    case HeroBannersCreate = 'hero_banners.create';
    case HeroBannersUpdate = 'hero_banners.update';
    case HeroBannersDelete = 'hero_banners.delete';

    case PromoBannersView = 'promo_banners.view';
    case PromoBannersCreate = 'promo_banners.create';
    case PromoBannersUpdate = 'promo_banners.update';
    case PromoBannersDelete = 'promo_banners.delete';

    case PopupBannersView = 'popup_banners.view';
    case PopupBannersCreate = 'popup_banners.create';
    case PopupBannersUpdate = 'popup_banners.update';
    case PopupBannersDelete = 'popup_banners.delete';

    case FeaturedCollectionsView = 'featured_collections.view';
    case FeaturedCollectionsCreate = 'featured_collections.create';
    case FeaturedCollectionsUpdate = 'featured_collections.update';
    case FeaturedCollectionsDelete = 'featured_collections.delete';

    // Settings & Shipping
    case SettingsView = 'settings.view';
    case SettingsUpdate = 'settings.update';
    case ShippingView = 'shipping.view';
    case ShippingUpdate = 'shipping.update';

    // Access Control (Users & Roles)
    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDelete = 'users.delete';
    case UsersAssignRoles = 'users.assign_roles';

    case RolesView = 'roles.view';
    case RolesCreate = 'roles.create';
    case RolesUpdate = 'roles.update';
    case RolesDelete = 'roles.delete';

    public function label(): string
    {
        return match ($this) {
            self::PanelAccess => 'Akses Panel Admin',
            self::DashboardViewRevenue => 'Lihat Omzet di Dashboard',
            self::DashboardViewOperations => 'Lihat Ringkasan Operasional Dashboard',
            self::ActivityLogView => 'Lihat Audit Log Aktivitas',

            self::OrdersView => 'Lihat Pesanan',
            self::OrdersUpdate => 'Ubah Detail Pesanan',
            self::OrdersVerifyPayment => 'Verifikasi Pembayaran Lunas',
            self::OrdersRejectReceipt => 'Tolak Bukti Transfer',
            self::OrdersProcess => 'Proses / Kemas Pesanan',
            self::OrdersShip => 'Kirim & Input Resi',
            self::OrdersDeliver => 'Tandai Pesanan Selesai',
            self::OrdersCancel => 'Batalkan Pesanan (Restock)',
            self::OrdersRefund => 'Tandai Dana Dikembalikan (Refund)',
            self::OrdersExport => 'Export Pesanan CSV',

            self::PromotionsView => 'Lihat Promosi & Kupon',
            self::PromotionsCreate => 'Buat Promosi & Kupon',
            self::PromotionsUpdate => 'Ubah Promosi & Kupon',
            self::PromotionsDelete => 'Hapus Promosi & Kupon',

            self::ProductsView => 'Lihat Produk',
            self::ProductsCreate => 'Tambah Produk',
            self::ProductsUpdate => 'Ubah Produk & Varian',
            self::ProductsDelete => 'Hapus Produk',
            self::ProductsExport => 'Export Katalog Produk',
            self::ProductsImport => 'Import Katalog Produk',

            self::CollectionsView => 'Lihat Koleksi',
            self::CollectionsCreate => 'Tambah Koleksi',
            self::CollectionsUpdate => 'Ubah Koleksi',
            self::CollectionsDelete => 'Hapus Koleksi',

            self::ColorSwatchesView => 'Lihat Color Swatches',
            self::ColorSwatchesCreate => 'Tambah Color Swatch',
            self::ColorSwatchesUpdate => 'Ubah Color Swatch',
            self::ColorSwatchesDelete => 'Hapus Color Swatch',

            self::FacetsView => 'Lihat Facet & Filter',
            self::FacetsCreate => 'Tambah Facet',
            self::FacetsUpdate => 'Ubah Facet & Nilai Facet',
            self::FacetsDelete => 'Hapus Facet',

            self::SizeGuidesView => 'Lihat Panduan Ukuran',
            self::SizeGuidesCreate => 'Buat Panduan Ukuran',
            self::SizeGuidesUpdate => 'Ubah Panduan Ukuran',
            self::SizeGuidesDelete => 'Hapus Panduan Ukuran',

            self::MediaAssetsView => 'Lihat Media Library',
            self::MediaAssetsCreate => 'Unggah Aset Media',
            self::MediaAssetsUpdate => 'Ubah Aset Media',
            self::MediaAssetsDelete => 'Hapus Aset Media',

            self::InventoryView => 'Lihat Manajemen Stok',
            self::InventoryAdjust => 'Restock & Stock Opname',
            self::StockMovementsView => 'Lihat Kartu Stok (Mutasi)',

            self::ReviewsView => 'Lihat Ulasan Produk',
            self::ReviewsCreate => 'Tambah Ulasan Produk',
            self::ReviewsUpdate => 'Ubah Ulasan Produk',
            self::ReviewsModerate => 'Moderasi Ulasan (Setujui / Tolak)',
            self::ReviewsDelete => 'Hapus Ulasan Produk',

            self::CustomersView => 'Lihat Data Pelanggan',

            self::NewsletterView => 'Lihat Subscriber Newsletter',
            self::NewsletterCreate => 'Tambah Subscriber Newsletter',
            self::NewsletterUpdate => 'Ubah Subscriber Newsletter',
            self::NewsletterDelete => 'Hapus Subscriber Newsletter',

            self::ArticlesView => 'Lihat Artikel & Blog',
            self::ArticlesCreate => 'Tulis Artikel & Blog',
            self::ArticlesUpdate => 'Ubah Artikel & Blog',
            self::ArticlesDelete => 'Hapus Artikel & Blog',

            self::PagesView => 'Lihat Halaman Statis',
            self::PagesCreate => 'Tambah Halaman Statis',
            self::PagesUpdate => 'Ubah Halaman Statis',
            self::PagesDelete => 'Hapus Halaman Statis',

            self::HeroBannersView => 'Lihat Hero Banner',
            self::HeroBannersCreate => 'Tambah Hero Banner',
            self::HeroBannersUpdate => 'Ubah Hero Banner',
            self::HeroBannersDelete => 'Hapus Hero Banner',

            self::PromoBannersView => 'Lihat Promo Banner',
            self::PromoBannersCreate => 'Tambah Promo Banner',
            self::PromoBannersUpdate => 'Ubah Promo Banner',
            self::PromoBannersDelete => 'Hapus Promo Banner',

            self::PopupBannersView => 'Lihat Popup Banner',
            self::PopupBannersCreate => 'Tambah Popup Banner',
            self::PopupBannersUpdate => 'Ubah Popup Banner',
            self::PopupBannersDelete => 'Hapus Popup Banner',

            self::FeaturedCollectionsView => 'Lihat Koleksi Pilihan',
            self::FeaturedCollectionsCreate => 'Tambah Koleksi Pilihan',
            self::FeaturedCollectionsUpdate => 'Ubah Koleksi Pilihan',
            self::FeaturedCollectionsDelete => 'Hapus Koleksi Pilihan',

            self::SettingsView => 'Lihat Pengaturan Toko',
            self::SettingsUpdate => 'Ubah Pengaturan Toko',
            self::ShippingView => 'Lihat Pengiriman (RajaOngkir)',
            self::ShippingUpdate => 'Ubah Kurir Pengiriman',

            self::UsersView => 'Lihat Daftar Pengguna',
            self::UsersCreate => 'Tambah Pengguna',
            self::UsersUpdate => 'Ubah Pengguna',
            self::UsersDelete => 'Hapus Pengguna',
            self::UsersAssignRoles => 'Tetapkan Role Pengguna',

            self::RolesView => 'Lihat Role & Permission',
            self::RolesCreate => 'Buat Role Baru',
            self::RolesUpdate => 'Ubah Role & Permission',
            self::RolesDelete => 'Hapus Role',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::PanelAccess,
            self::DashboardViewRevenue,
            self::DashboardViewOperations,
            self::ActivityLogView => 'Panel & Monitoring',

            self::OrdersView,
            self::OrdersUpdate,
            self::OrdersVerifyPayment,
            self::OrdersRejectReceipt,
            self::OrdersProcess,
            self::OrdersShip,
            self::OrdersDeliver,
            self::OrdersCancel,
            self::OrdersRefund,
            self::OrdersExport => 'Pesanan',

            self::PromotionsView,
            self::PromotionsCreate,
            self::PromotionsUpdate,
            self::PromotionsDelete => 'Promosi & Kupon',

            self::ProductsView,
            self::ProductsCreate,
            self::ProductsUpdate,
            self::ProductsDelete,
            self::ProductsExport,
            self::ProductsImport,
            self::CollectionsView,
            self::CollectionsCreate,
            self::CollectionsUpdate,
            self::CollectionsDelete,
            self::ColorSwatchesView,
            self::ColorSwatchesCreate,
            self::ColorSwatchesUpdate,
            self::ColorSwatchesDelete,
            self::FacetsView,
            self::FacetsCreate,
            self::FacetsUpdate,
            self::FacetsDelete,
            self::SizeGuidesView,
            self::SizeGuidesCreate,
            self::SizeGuidesUpdate,
            self::SizeGuidesDelete,
            self::MediaAssetsView,
            self::MediaAssetsCreate,
            self::MediaAssetsUpdate,
            self::MediaAssetsDelete => 'Katalog',

            self::InventoryView,
            self::InventoryAdjust,
            self::StockMovementsView => 'Inventori & Stok',

            self::ReviewsView,
            self::ReviewsCreate,
            self::ReviewsUpdate,
            self::ReviewsModerate,
            self::ReviewsDelete,
            self::CustomersView,
            self::NewsletterView,
            self::NewsletterCreate,
            self::NewsletterUpdate,
            self::NewsletterDelete => 'Pelanggan & Interaksi',

            self::ArticlesView,
            self::ArticlesCreate,
            self::ArticlesUpdate,
            self::ArticlesDelete,
            self::PagesView,
            self::PagesCreate,
            self::PagesUpdate,
            self::PagesDelete,
            self::HeroBannersView,
            self::HeroBannersCreate,
            self::HeroBannersUpdate,
            self::HeroBannersDelete,
            self::PromoBannersView,
            self::PromoBannersCreate,
            self::PromoBannersUpdate,
            self::PromoBannersDelete,
            self::PopupBannersView,
            self::PopupBannersCreate,
            self::PopupBannersUpdate,
            self::PopupBannersDelete,
            self::FeaturedCollectionsView,
            self::FeaturedCollectionsCreate,
            self::FeaturedCollectionsUpdate,
            self::FeaturedCollectionsDelete => 'Tampilan & Konten',

            self::SettingsView,
            self::SettingsUpdate,
            self::ShippingView,
            self::ShippingUpdate => 'Pengaturan & Pengiriman',

            self::UsersView,
            self::UsersCreate,
            self::UsersUpdate,
            self::UsersDelete,
            self::UsersAssignRoles,
            self::RolesView,
            self::RolesCreate,
            self::RolesUpdate,
            self::RolesDelete => 'Akses & Keamanan (RBAC)',
        };
    }

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(
            static fn (self $permission): string => $permission->value,
            self::cases(),
        );
    }

    /**
     * Group permission enum cases by domain label for UI checklists.
     *
     * @return array<string, list<self>>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::cases() as $permission) {
            $groups[$permission->group()][] = $permission;
        }

        return $groups;
    }
}
