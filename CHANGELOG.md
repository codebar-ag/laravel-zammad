# Changelog

All notable changes to `laravel-zammad` will be documented in this file.

## Unreleased

### Changed
- PHP 8.6 and later are supported (`require.php` `^8.5`).

### Security
- Saloon 4 is required (`saloonphp/saloon` `^4.0`, `saloonphp/laravel-plugin` `^4.0|^5.0`). Saloon 3 is no longer
  allowed because of GHSA-rf88-776r-rcq9, GHSA-f7xc-5852-fj99 and GHSA-c83f-3xp6-hfcp.

## v14.0.0 - 2026-12-08

### Breaking
- PHP 8.5 and Laravel 13 are required; PHP 8.2–8.4 and Laravel 12 are no longer supported.
- The version jumps from v12 to v14 to align with the other codebar-ag packages; there is no v13 release. The public API is unchanged.

### Fixed
- `object_reference_error_ignore` is honoured when HTTP retries are enabled.

### Changed
- Allow `guzzlehttp/guzzle` ^8 (^7.8 stays supported).
- Allow `pestphp/pest` ^5 for development.
- Tests that call a live Zammad instance are in the `live` group: `composer test` runs offline, `composer test-live` runs the live group.

### 2.0.2beta - 2022-07-07

#### Critical

**Comment DTO**

- Replaced $body_without_blockquote variable with $body_filtered
- Dropped $body_only_blockquote

#### Core
- Dropped support for PHP versions below < 8.1
- Replaced PHPUnit for PEST
- Moved HTTP requests to a dedicated class `RequestClass.php`

#### Improvements

- Added dynamic retry values for failed HTTP requests that can be set via the configuration file.
- You can now pass User attributes within the searchOrCreateByEmail method to update or create user
  attributes within the same request.
- Added a dynamic HTML Stripe-Out possibiliites via configuration file.
- Define via configuration variable if a 'Unprocessable Entity' response related to an object reference should be
  ignored. [More information](https://docs.zammad.org/en/latest/api/user.html#update).

#### Features

- Create & Update Zammad Objects
- Update Zammad User

### 1.0.0 - 2021-07-22

- Stable release.

### 0.1.2 - 2021-05-19

- Added `origin_by_id` to the comment DTO
- Added `sender` to the comment DTO

### 0.1.1 - 2021-05-18

- Added `body_without_blockquote` and `body_only_blockquote` attribute to the
  comment DTO

### 0.1.0 - 2021-05-18

- ⚠️ [Breaking Change] Changed `user_id` to `customer_id` in the ticket DTO
- Added sender_id for the comment DTO
- Optional subject for the comment DTO
- Added ticket showWithComment endpoint
- Added URL for the attachment DTO

## 0.0.1 - 2021-04-21

- Facade was not registered correct.

## 0.0.0 - 2021-04-21

- 🎉 initial release
