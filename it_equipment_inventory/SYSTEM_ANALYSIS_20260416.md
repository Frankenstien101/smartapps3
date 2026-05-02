# System analysis - 2026-04-16

## Scope reviewed
- `stock_out.php`
- `finance_requests.php`
- `site_receive.php`
- `device_dispatch.php`
- auth/site helpers in `includes/auth.php`
- config bootstrap in `config/db.php`
- uploaded video flow showing LCD release -> finance requests check

## Root cause found from the reported issue
### Symptom
- LCD **Confirm Release** looked like it was not working.
- New LCD request did not appear in **Finance Requests**.

### Actual cause
- In `stock_out.php`, the Site field is required.
- The page auto-filled Site from the selected requester's `users.site` value.
- That auto-fill used the raw database value directly.
- If the raw site text was not an exact match for a valid option in the Site dropdown, the browser treated the field as invalid and blocked submission.
- Since the request was never saved to `stock_transactions`, nothing new could appear in `finance_requests.php`.

## Fix implemented
- Normalized requester sites before using them.
- Added safer client-side site mapping and valid fallback selection.
- Added safer server-side normalization for the incoming Site value.
- Added requester display fallback when `full_name` is empty.

## Files changed
- `stock_out.php`
- `FIX_NOTES.md`

## Static checks completed
- PHP syntax check passed for all PHP files.
- Request flow reviewed:
  - `stock_out.php` writes to `stock_transactions`
  - `finance_requests.php` reads from `stock_transactions`
  - `site_receive.php` updates receive status
  - `device_dispatch.php` handles serialized dispatch separately

## Notes about the rest of the system
- General structure is consistent: stock-out/outbound records are centralized in `stock_transactions` and reused by finance/site receive/reporting pages.
- Multi-site support already exists in auth/users management, but the old requester auto-fill in `stock_out.php` was not using that normalization safely.
- No new SQL migration is required for this fix.

## Recommended retest
1. Open `stock_out.php`
2. Select an LCD item
3. Choose a requester
4. Confirm that Site auto-fills to a valid site
5. Submit **Confirm Release**
6. Open `finance_requests.php`
7. Verify the new row is now listed
