# System Analysis - 2026-04-16 v2

## Scope reviewed
- `stock_out.php`
- `finance_requests.php`
- `includes/auth.php`
- related item/site/request flow used by inventory release

## What the video behavior indicates
The video shows the user filling out the release form correctly, clicking `Confirm Release`, and then staying on the same page with the same values still present. That pattern matches a POST that reached the page **but was ignored by the PHP save block**.

## Final root cause chain
1. User clicks `Confirm Release`
2. JavaScript submit handler runs
3. Submit button is immediately disabled and text changes to `Saving...`
4. Browser submits the form without the submit button's `name=stock_out` in the POST body
5. PHP save block checks only `isset($_POST['stock_out'])`
6. Save logic is skipped
7. No row is inserted into `stock_transactions`
8. `finance_requests.php` has nothing new to display

## Why both LCD and 2ply failed
Because both flows go through the same `stock_out.php` submit handler. The failure was not limited to LCD logic.

## Why the first fix alone was not enough
The earlier site normalization fix solved one possible blocker, but the bigger blocker was the submit-event behavior. Even with a valid site value, the request could still be ignored by PHP if the button name was omitted.

## Additional usability issue found
The item picker visually allowed mixed selection of LCD and non-LCD items before submit. The server rejects this, but allowing it in the picker caused extra confusion during testing.

## Integrity check of the display path
`finance_requests.php` reads from `stock_transactions` where `transaction_type='out'`.
So as long as `stock_out.php` inserts successfully, the released item should appear there without extra changes.

## Static verification performed
- patched `stock_out.php`
- ran PHP syntax validation on all PHP files in the project
- rechecked the release -> finance request data flow in code

## Limitation
This environment does not include your live browser + MySQL runtime, so I could not perform a real end-to-end click test against your actual localhost instance here. The fix is based on direct code-path analysis and the submitted video behavior.
