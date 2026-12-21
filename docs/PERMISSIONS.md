# Permissions and Stage 03 integration

The canonical registry and dependencies are in app/Support/Permissions.php. Keys are denied by default. A user must be active. Owners receive all registered keys; active employees receive orders.view automatically and other keys only when explicitly granted. Guests, legacy accounts and merchants have no administrative grants.

| Group | Exact abilities |
| --- | --- |
| orders | orders.view, orders.create_manual, orders.edit_customer, orders.edit_lines, orders.change_tracking, orders.confirm, orders.cancel, orders.reverse_status, orders.override_price, orders.manage_tracking_labels, orders.export_shipping |
| payments | payments.view, payments.record, payments.edit, payments.void, payments.manage_accounts |
| refunds | refunds.request, refunds.decide, refunds.execute |
| stock | stock.view, stock.adjust, stock.review_returns, stock.view_movements |
| catalog | catalog.manage_products, catalog.publish, catalog.archive_restore, catalog.manage_brands, catalog.manage_categories, catalog.manage_media |
| promotions | promotions.manage_discounts, promotions.manage_merchandise_coupons, promotions.manage_delivery_coupons |
| settings | settings.manage_delivery_fees, settings.manage_banners, settings.manage_search_suggestions, settings.manage_links, settings.manage_pending_reminders |
| merchants | merchants.view, merchants.decide, merchants.set_activation |
| employees | employees.view, employees.create, employees.edit, employees.set_activation, employees.manage_permissions |
| reports | reports.view, reports.export_excel, reports.view_audit |
| notifications | notifications.read_own, notifications.manage_settings |
| backups | backups.view, backups.create, backups.download, backups.restore |

Grant `orders.export_shipping` for the shipping workbook available from the order list. It does not grant financial report access and the workbook contains only order identifiers, customer contact and address fields, and delivery status.

Actions in employees, merchants, payments, stock and backups require their group's view grant. reports.export_excel requires reports.view. Other actions have no registry dependency. The owner alone can delegate backup keys; delegated staff cannot change owner accounts, their own grants, or a target holding privileges they lack. Employee edits and grants are checked again under row locks. A version field rejects stale grant changes.

Use `Gate::authorize('catalog.manage_products')` or `$user->can('catalog.publish')` for catalog actions. Use `app(App\Support\PricingAudience::class)->resolve(auth()->user())` to obtain retail or wholesale. The latter is returned only for an active approved merchant, regardless of quantity. Never cache wholesale representations publicly. Future cart and coupon code must refresh quotes after login, logout or eligibility changes.

Disabling an account increments its session version, clears its persistent login token and removes its database sessions when using the default database connection. Middleware rejects old sessions on the next request across session drivers. Re-enabling requires a fresh login. The application does not issue persistent login cookies. Permission checks read current account data on each request and use no authorization cache.
