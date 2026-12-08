# MageSuite_Gdpr

## Overview

- Module: `MageSuite_Gdpr`
- Namespace: `MageSuite\Gdpr`
- Package: `creativestyle/magesuite-gdpr`
- GitLab repo: `magesuite/gdpr`
- Project: reusable MageSuite module
- Depends on:
  - `Magento_User`: role edit form (`Role\Tab\Info` preference), `admin_permissions_role_prepare_save` event (the only declared sequence)
  - `Magento_Authorization`: `authorization_role` column, `authorization_rule` migration
  - `Magento_Sales`, `Magento_Customer`, `Magento_Payment`, `Magento_Ui`, `Magento_Backend`: plugin targets (not declared, see Known inaccuracies)
- Admin config: none; the switch lives on System > User Roles > Role Info, fieldset "GDPR Access"
- ACL: `MageSuite_Gdpr::gdpr_config` (who may change a role's GDPR access)
- Access check: `Model/Authorization/CanAccessCustomerData.php`; action check: `Helper/CustomerDataVisibility.php`

## Summary

Hides customer personal data in the Magento admin from admin roles without GDPR access: names, emails, addresses, dates of birth and VAT IDs are masked (`J***`, random birth dates) in customer, customer-online and sales grids, their CSV/XML exports, the order/invoice/credit memo/shipment views and PDFs, payment details are replaced by a notice, and the customer edit and order address edit pages show "Access Denied". Admin actions that expose data without masking (newsletter subscribers, admin order create/edit, customer reports, abandoned carts, shipping labels) return 403. Access is a per-role "Allow Access To Sensitive Data" flag, which only roles with the `MageSuite_Gdpr::gdpr_config` ACL resource can change.

## Features

### 1. Per-role GDPR access flag (MGS-5581)

- Why: the old ACL "hide customer data" hid data from roles with "All" resources; access is now an explicit role flag
- Entry: `Block/Role/Tab/Info.php` preference for `Magento\User\Block\Role\Tab\Info` (`etc/adminhtml/di.xml`); `Observer/Role/AddGdprAccess.php` on `admin_permissions_role_prepare_save` (`etc/adminhtml/events.xml`)
- DB: `authorization_role.gdpr_access` smallint, default `0` (`etc/db_schema.xml`)
- Logic:
  - field and observer act only when the current admin is allowed `MageSuite_Gdpr::gdpr_config` (`Model/Authorization/CanChangeGdprAccess.php`)
  - `CanAccessCustomerData` reads `gdpr_access` of the logged-in admin's role from the backend session
- Gotchas:
  - default `0`: on a fresh install every role, including Administrators, sees masked data until the flag is set
  - `Setup/Patch/Data/MigrateGdprAccess.php` migrates the old `MageSuite_Gdpr::gdpr` ACL rule: `allow` (= hide) → `gdpr_access 0` + `gdpr_config` deny, otherwise `gdpr_access 1` + `gdpr_config` allow; then deletes the `::gdpr` and `::hide_customer_data` rules
  - the preference replaces the core role tab block; another module preferring the same block conflicts

### 2. Anonymized admin actions (M2C-2370, P2G-848, MGS-5897)

- Entry: `Helper/CustomerDataVisibility::shouldDataBeAnonymized()`, action lists as virtual types of `Model/HideCustomerData/AbstractAnonymizedAction.php` injected as `anonymizedActionsProviders` (`etc/di.xml`)
- Logic:
  - true only in `adminhtml` area and when the lowercased full action name is in a list (customer edit, `mui_index_render`, `mui_export_gridTo*`, order/invoice/creditmemo/shipment views, prints and PDF mass actions, `sales_order_address`)
  - each name also matches with an `action` suffix (`printAction` routes reach the controller as `sales_invoice_printaction`)
  - every hider checks both: masked only when the action is listed AND the role lacks GDPR access
- Gotchas:
  - outside listed actions nothing is masked: new admin pages showing customer data must be added to a provider list (or to feature 4), REST/GraphQL/CLI are never masked
  - a new provider is added as an item of `anonymizedActionsProviders` in `di.xml`

### 3. Data masking

- Entry (all global `etc/di.xml`, sortOrder 10):
  - `Plugin/Magento/Ui/Component/Listing/HideCustomerData.php` `afterGetDataSourceData`, grids from `Model/HideCustomerData/Grid/*` (`sales_order_*` grids, `customer_listing`, `customer_online_grid`)
  - `Plugin/Magento/Framework/View/Element/UiComponent/DataProvider/Reporting/HideCustomerData.php` `afterSearch`, export data sources from `Model/HideCustomerData/Export/*`
  - `Plugin/Magento/Sales/Model/Order/HideCustomerData.php` `afterGetCustomerEmail`/`afterGetCustomerName`; `Plugin/Magento/Sales/Model/Order/Address/HideAddressData.php` `afterGetData` (single key and whole-array calls)
  - `Plugin/Magento/Sales/Block/Adminhtml/Order/Payment/HideCustomerData.php` `aroundToHtml`, `Plugin/Magento/Payment/Block/Info/HideCustomerData.php` `aroundToPdf`: notice "Payment details are not shown..."
- Logic (`Model/HideCustomerData/AbstractHider.php`):
  - strings keep the first character, rest `*` (length kept); strings shorter than 2 unchanged
  - `YYYY-MM-DD` values become a random date between 1918 and 2000 (different on each render)
- Gotchas:
  - grid matching uses the listing `name` / search request name; a renamed or custom listing is not masked until added to a `Grid`/`Export` class
  - `country_id` of order addresses is masked too (`U*`), so code that resolves a country from the address gets an invalid ID on these pages

### 4. Access denied pages and restricted actions (MGS-5897)

- Entry: `Plugin/Magento/Customer/Controller/Adminhtml/Index/Edit/AccessDeniedPageOnCustomerEdit.php`, `Plugin/Magento/Sales/Controller/Adminhtml/Order/Address/AccessDeniedPageOnAddressEdit.php` (`around` `execute`, global, sortOrder 10): replace the form block with an "Access Denied" text
- Entry: `Plugin/Magento/Backend/App/AbstractAction/DenyAccessToRestrictedAction.php` `around` `dispatch` on `Magento\Backend\App\AbstractAction`, `etc/adminhtml/di.xml`, sortOrder 110; prefixes injected into `Model/Authorization/IsActionRestricted.php` (`etc/di.xml`)
- Logic:
  - restricted when an admin is logged in, has no GDPR access and the lowercased full action name starts with a listed prefix: `newsletter_subscriber_`, `newsletter_problem_`, `sales_order_create_`, `sales_order_edit_`, customer/abandoned-cart/review reports and their exports, shipping label prints
  - response: HTTP 403 with the `adminhtml_denied` layout
- Gotchas:
  - sortOrder 110 keeps it after core `adminAuthentication` (100): a revoked or expired session is logged out and redirected instead of getting a 403 (covered by a test)
  - admins without GDPR access cannot create or edit orders in the admin

## Known inaccuracies

- `etc/module.xml` sequences only `Magento_User`; `Magento_Sales`, `Magento_Customer`, `Magento_Payment`, `Magento_Ui`, `Magento_Backend`, `Magento_Authorization` are missing
- `etc/db_schema_whitelist.json` is missing for the `authorization_role.gdpr_access` column
- `Setup/Patch/Data/MigrateGdprAccess.php` uses raw table names (`authorization_rule`, `authorization_role`) without `getTableName()`, so it breaks with a table prefix
- unused injected dependencies: `$authorization` in `Helper/CustomerDataVisibility.php`, `$customerDataVisibility` in `Block/Role/Tab/Info.php`
- `README.md` only links to an external documentation page

## Tests

- `Test/Integration/Controller/Adminhtml/`: customer grid, customer edit, order grid, order view (masked vs. granted), invoice PDF via `printAction` alias, restricted newsletter grid (403, granted, revoked session), case-insensitive action match
- `vendor/bin/phing tests:integration -Dfolder=vendor/creativestyle/magesuite-gdpr/Test/Integration/` (run as in `mgs-cli`)
- Expected masked lengths in `OrderGridTest` depend on the Magento version (branches for 2.4.4, 2.4.5, 2.4.9 fixtures)
- Not covered: exports (`Reporting` plugin), customer online grid, role form/observer, migration patch, credit memo/shipment PDFs
