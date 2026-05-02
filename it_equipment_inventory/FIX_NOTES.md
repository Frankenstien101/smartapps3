# Fix notes - 2026-04-16

## Main issue fixed
- Fixed the `stock_out.php` requester-to-site auto-fill logic.
- The old script copied the raw `users.site` value directly into the Site dropdown.
- When a user record contained a site value that did not exactly match the dropdown options (for example lowercase, multi-site text like `BXU,CDO`, or other non-normalized formats), the Site field became invalid/blank.
- Because Site is required, **Confirm Release** silently failed in the browser and the LCD request never reached `finance_requests.php`.

## Hardening applied
- Normalized requester site values using the same multi-site helper already used by auth.
- Added safe requester display fallback (`full_name` -> `username`).
- Added safer client-side site resolution so only valid dropdown options are applied.
- Added fallback to a valid default site when requester site data is malformed.
- Normalized posted site value on the server before saving the transaction.

## Expected result after fix
1. Select an LCD item in `stock_out.php`.
2. Choose `Requested By`.
3. The Site field should auto-fill with a valid site and stay selectable.
4. Clicking **Confirm Release** should save successfully.
5. The saved outbound request should appear in `finance_requests.php`.
