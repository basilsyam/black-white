@props(['mobile' => false])
@php($navId = $mobile ? 'admin-mobile-nav' : 'admin-desktop-nav')
<nav id="{{ $navId }}" class="admin-nav" aria-label="{{ __('ui.navigation') }}">
    @can('reports.view')
        <a href="{{ route('admin.dashboard') }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/></svg>
            <span>{{ __('reports.dashboard') }}</span>
        </a>
    @endcan

    @can('orders.view')
        <p>{{ __('ui.admin_ui.operations') }}</p>
        <a href="{{ route('admin.orders.index') }}" @if(request()->routeIs('admin.orders.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 2h9l4 4v16H6zM14 2v5h5M9 11h7M9 15h7"/></svg>
            <span>{{ __('order.orders') }}</span>
        </a>
    @endcan

    @can('catalog.manage_products')
        <a href="{{ route('admin.products.index') }}" @if(request()->routeIs('admin.products.index', 'admin.products.create', 'admin.products.edit', 'admin.products.show', 'admin.variants.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7l8-4 8 4-8 4-8-4zm0 0v10l8 4 8-4V7M12 11v10"/></svg>
            <span>{{ __('catalog.products') }}</span>
        </a>
        <a href="{{ route('admin.products.import-export.index') }}" @if(request()->routeIs('admin.products.import-export.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 19h16"/></svg>
            <span>{{ __('cu03.import.title') }}</span>
        </a>
    @endcan
    @can('catalog.manage_media')
        <a href="{{ route('admin.products.missing-images') }}" @if(request()->routeIs('admin.products.missing-images')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10.5" r="1.5"/><path d="M21 15l-5-5L5 19"/></svg>
            <span>{{ __('cu03.missing_images.title') }}</span>
        </a>
    @endcan

    @can('stock.view')
        <a href="{{ route('admin.inventory.index') }}" @if(request()->routeIs('admin.inventory.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v16H4zM4 9h16M9 4v16"/></svg>
            <span>{{ __('ui.common.inventory') }}</span>
        </a>
    @endcan

    @can('merchants.view')
        <a href="{{ route('admin.merchant-applications.index') }}" @if(request()->routeIs('admin.merchant-applications.*', 'admin.merchants.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10l2-6h14l2 6M5 10v10h14V10M9 20v-6h6v6"/></svg>
            <span>{{ __('f17.admin.nav_title') }}</span>
        </a>
    @endcan

    @if (auth()->user()?->account_type === 'owner')
        <a href="{{ route('admin.wholesale-settings.index') }}" @if(request()->routeIs('admin.wholesale-settings.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18M5 8h14M5 16h14"/></svg>
            <span>{{ __('f18.settings.nav_title') }}</span>
        </a>
    @endif

    @can('customers.view')
        <a href="{{ route('admin.customers.index') }}" @if(request()->routeIs('admin.customers.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/></svg>
            <span>{{ __('f16.staff.nav_title') }}</span>
        </a>
    @endcan

    @if(auth()->user()?->can('loyalty.view_retail') || auth()->user()?->can('loyalty.view_wholesale') || auth()->user()?->can('loyalty.view_ledger') || auth()->user()?->can('loyalty.view_reports') || auth()->user()?->can('loyalty.manage_settings') || auth()->user()?->can('loyalty.manage_visibility'))
        <a href="{{ route('admin.loyalty.index') }}" @if(request()->routeIs('admin.loyalty.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2l2.9 6.26L22 9.27l-5 4.87L18.18 22 12 18.56 5.82 22 7 14.14l-5-4.87 7.1-1.01L12 2z"/></svg>
            <span>{{ __('loyalty.nav_title') }}</span>
        </a>
    @endif

    @can('notifications.read_own')
        <a href="{{ route('admin.notifications.index') }}" @if(request()->routeIs('admin.notifications.*') && !request()->routeIs('admin.notifications.preferences')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 10-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
            <span>{{ __('notifications.notifications') }}</span>
        </a>
    @endcan

    @can('reports.view')
        <p>{{ __('ui.admin_ui.insights') }}</p>
        <a href="{{ route('admin.reports.orders') }}" @if(request()->routeIs('admin.reports.orders')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg>
            <span>{{ __('ui.common.orders_report') }}</span>
        </a>
        <a href="{{ route('admin.reports.sales') }}" @if(request()->routeIs('admin.reports.sales')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V5M4 19h16M7 16l4-5 4 3 5-7"/></svg>
            <span>{{ __('ui.common.product_sales') }}</span>
        </a>
        <a href="{{ route('admin.reports.promotions') }}" @if(request()->routeIs('admin.reports.promotions')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V5M4 19h16M7 15l3-3 3 2 5-6"/></svg>
            <span>{{ __('ui.common.promotions_report') }}</span>
        </a>
        <a href="{{ route('admin.reports.employees') }}" @if(request()->routeIs('admin.reports.employees')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0114 0M18 11h4M20 9v4"/></svg>
            <span>{{ __('ui.common.employee_activity') }}</span>
        </a>
    @endcan
    @can('stock.view_movements')
        <a href="{{ route('admin.reports.inventory') }}" @if(request()->routeIs('admin.reports.inventory')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v16H4zM4 9h16M9 4v16"/></svg>
            <span>{{ __('ui.common.inventory_report') }}</span>
        </a>
    @endcan
    @can('payments.view')
        <a href="{{ route('admin.reports.financial') }}" @if(request()->routeIs('admin.reports.financial')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18v12H3zM3 10h18M7 15h4"/></svg>
            <span>{{ __('ui.common.financial_report') }}</span>
        </a>
    @endcan

    @can('catalog.manage_brands')
        <p>{{ __('ui.admin_ui.catalog') }}</p>
        <a href="{{ route('admin.brands.index') }}" @if(request()->routeIs('admin.brands.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z"/></svg>
            <span>{{ __('catalog.brands') }}</span>
        </a>
    @endcan
    @can('catalog.manage_categories')
        <a href="{{ route('admin.categories.index') }}" @if(request()->routeIs('admin.categories.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h7l2 3h9v11H3zM3 7V4h7l2 3"/></svg>
            <span>{{ __('catalog.categories') }}</span>
        </a>
    @endcan
    @can('settings.manage_search_suggestions')
        <a href="{{ route('admin.suggestions.index') }}" @if(request()->routeIs('admin.suggestions.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M16 16l5 5"/></svg>
            <span>{{ __('catalog.search_suggestions') }}</span>
        </a>
    @endcan
    @can('settings.manage_home_picks')
        <a href="{{ route('admin.picks.index') }}" @if(request()->routeIs('admin.picks.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.8 6.2 20.9l1.1-6.5L2.6 9.8l6.5-.9z"/></svg>
            <span>{{ __('f08.picks.nav_title') }}</span>
        </a>
    @endcan
    @can('settings.manage_banners')
        <a href="{{ route('admin.homepage-sections.index') }}" @if(request()->routeIs('admin.homepage-sections.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h18v16H3zM3 9h18M10 9v11"/></svg>
            <span>{{ __('cu04.title') }}</span>
        </a>
    @endcan
    @can('settings.manage_price_filters')
        <a href="{{ route('admin.price-filters.index') }}" @if(request()->routeIs('admin.price-filters.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h10M4 17h6M18 11v8M15 16l3 3 3-3"/></svg>
            <span>{{ __('f08.price.title') }}</span>
        </a>
    @endcan

    @can('promotions.manage_discounts')
        <p>{{ __('ui.admin_ui.commercial') }}</p>
        <a href="{{ route('admin.offers.index') }}" @if(request()->routeIs('admin.offers.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 13l-7 7L3 10V3h7l10 10zM7 7h.01"/></svg>
            <span>{{ __('ui.common.offers') }}</span>
        </a>
        <a href="{{ route('admin.promotional-offers.index') }}" @if(request()->routeIs('admin.promotional-offers.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12v8a2 2 0 01-2 2H6a2 2 0 01-2-2v-8M2 7h20v5H2zM12 22V7M12 7H7.5a2.5 2.5 0 010-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 000-5C13 2 12 7 12 7z"/></svg>
            <span>{{ __('promotional_offers.nav_title') }}</span>
        </a>
    @endcan
    @canany(['promotions.manage_merchandise_coupons', 'promotions.manage_delivery_coupons'])
        <a href="{{ route('admin.coupons.index') }}" @if(request()->routeIs('admin.coupons.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 000 4v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4a2 2 0 000-4zM8 8v8"/></svg>
            <span>{{ __('ui.common.coupons') }}</span>
        </a>
    @endcan
    @can('payments.manage_accounts')
        <a href="{{ route('admin.transfer-accounts.index') }}" @if(request()->routeIs('admin.transfer-accounts.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18M7 15h4"/></svg>
            <span>{{ __('ui.common.transfer_accounts_summary') }}</span>
        </a>
    @endcan
    @can('settings.manage_links')
        <a href="{{ route('admin.storefront-links.index') }}">{{ __('info.contact.title') }}</a>
    @endcan
    @can('settings.manage_delivery_fees')
        <a href="{{ route('admin.delivery-regions.index') }}" @if(request()->routeIs('admin.delivery-regions.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h13v11H3zM16 10h3l2 3v4h-5zM7 20a2 2 0 100-4 2 2 0 000 4zM18 20a2 2 0 100-4 2 2 0 000 4z"/></svg>
            <span>{{ __('order.delivery_region') }}</span>
        </a>
    @endcan
    @can('orders.manage_tracking_labels')
        <a href="{{ route('admin.order-statuses.index') }}" @if(request()->routeIs('admin.order-statuses.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14v16H5zM8 8h8M8 12h8M8 16h5"/></svg>
            <span>{{ __('ui.common.order_statuses') }}</span>
        </a>
    @endcan

    @can('notifications.manage_settings')
        <p>{{ __('notifications.notifications') }}</p>
        <a href="{{ route('admin.notifications.preferences') }}" @if(request()->routeIs('admin.notifications.preferences')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.93 4.93l2.12 2.12M16.95 16.95l2.12 2.12M2 12h3M19 12h3M4.93 19.07l2.12-2.12M16.95 7.05l2.12-2.12"/></svg>
            <span>{{ __('notifications.preferences') }}</span>
        </a>
    @endcan

    @can('employees.view')
        <p>{{ __('ui.admin_ui.administration') }}</p>
        <a href="{{ route('admin.employees.index') }}" @if(request()->routeIs('admin.employees.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0114 0M16 11a4 4 0 010-7M17 14a6 6 0 015 7"/></svg>
            <span>{{ __('accounts.employees') }}</span>
        </a>
    @endcan
    @can('reports.view_audit')
        <a href="{{ route('admin.audit.index') }}" @if(request()->routeIs('admin.audit.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8v5l3 2M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span>{{ __('accounts.audit') }}</span>
        </a>
    @endcan
    @can('backups.view')
        <a href="{{ route('admin.backups.index') }}" @if(request()->routeIs('admin.backups.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 2 3.6 3 8 3s8-1 8-3V5M4 11v6c0 2 3.6 3 8 3s8-1 8-3v-6"/></svg>
            <span>{{ __('reports.backups') }}</span>
        </a>
    @endcan
</nav>
