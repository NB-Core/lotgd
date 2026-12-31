# Legacy PHP 8.2 Installation Guide

This project requires PHP 8.3 or newer (`composer.json`, the installer and Composer's platform check in `vendor/` all enforce it). If your hosting provider only offers PHP 8.2, the adjustments below loosen those checks. PHP 8.2 is not tested or supported: CI runs 8.3 and 8.4, and the development tools cannot run on 8.2.

## Before you begin
- Ensure your PHP 8.2 environment includes the required extensions: `mysqli`, `pdo_mysql` and `mbstring`.
- Back up your database and any customized files before making changes.
- Run all Composer commands with the same PHP 8.2 CLI that will power the site. Composer is needed for this; the `vendor/` directory shipped with the game refuses to load on PHP 8.2.

## Step-by-step changes
1. **Adjust Composer's requirement and platform setting**  
   In `composer.json`, change both values:
   ```json
   "require": {
       "php": ">=8.2"
   }
   ```
   ```json
   "config": {
       "platform": {
           "php": "8.2.0"
       }
   }
   ```
   Keep the other entries in both sections. Changing only the platform setting makes Composer fail, because the root requirement would still ask for 8.3.

2. **Refresh the lock file and `vendor/` under PHP 8.2**
   ```bash
   composer update --lock
   composer install --no-dev
   ```
   The first command records the new requirement in `composer.lock` without changing package versions; the second rebuilds `vendor/`, including `vendor/composer/platform_check.php`, which otherwise stops every request with "Your Composer dependencies require a PHP version >= 8.3.0".

3. **Relax the installer check**  
   In `install/lib/Requirements.php`, change
   ```php
   const MIN_PHP_VERSION = '8.3.0';
   ```
   to
   ```php
   const MIN_PHP_VERSION = '8.2.0';
   ```
   `installer.php` uses this constant for its requirements page and message.

4. **Document the legacy runtime**  
   To help other maintainers, note the temporary PHP 8.2 requirement in your internal documentation or server provisioning scripts.

## Post-install checklist
- Browse through the installer and first login and check the PHP error log for errors.
- `composer test` and `composer static` are not available: the tools in `tools/` (PHPUnit 12) require PHP 8.3.
- Plan your upgrade back to PHP 8.3 or newer before PHP 8.2 reaches end-of-life (security support ends 31 December 2026).

## Reverting the changes
When PHP 8.3 becomes available for you, revert the edits above by restoring `composer.json`, `composer.lock`, `vendor/` and `install/lib/Requirements.php` from the release (or checking out the latest upstream release). No reinstallation of the game is needed.
