# IT Equipment Inventory System (PHP + CSS + MySQL)

## New features added
- Admin, Finance, and User accounts
- Site support: DVO, KOR, BXU, CDO, OZA, ZAM
- Finance Requests page to monitor requests per site
- Site Receive page so users can update Pending / Received
- SFA / Laptop stock modal popup in Items page
- SFA / LCD details in stock out
- Reports now show site, receive status, and received date

## Default accounts
- Admin: `admin` / `admin123`
- Finance: `finance` / `admin123`
- Sample user: `dvo.user` / `admin123`

## Setup
1. Put folder inside `htdocs/it_equipment_inventory`
2. Import `sql/it_inventory.sql`
3. Update `config/db.php` if needed
4. Open in browser

## If you already have an existing database
Run this file in phpMyAdmin:
- `sql/update_finance_site_features.sql`

## Main pages
- `items.php`
- `stock_out.php`
- `reports.php`
- `sfa_lcd_report.php`
- `finance_requests.php`
- `site_receive.php`
- `users.php`


Additional SQL patch:
- Run sql/update_receive_status_to_deliver.sql to make sure receive_status accepts to_deliver.
