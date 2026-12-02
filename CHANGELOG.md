# Changelog

## 1.2.0 - 2026-12-01

### Added

- Added multi-row staff selection, including selection of all currently visible records.
- Added bulk activation, deactivation, deletion, and export for selected staff.
- Added the official Excel staff template and full or selected staff exports.
- Added Excel staff import with validation preview and Append, Merge, and Replace modes.

### Improved

- Added a responsive, accessible import workflow with clearer preview counts, validation feedback, and final results.
- Added bundled production Excel dependencies, so hosting servers do not need to run Composer.
- Preserved existing staff, settings, public recipient routing, and shortcode behavior when upgrading from 1.1.0.

### Fixed

- Improved import safety with workbook validation, record identity checks, stale-preview protection, and no-op handling.
- Improved temporary upload and browser-state cleanup, persistence failure handling, and protection against duplicate in-flight imports.

## 1.1.0 - 2026-11-28

### Administration

- Refined the administration interface, staff search, filters, sorting, and workflow-context preservation.
- Improved staff-editor and settings validation, advisory duplicate warnings, and unsaved-change protection.
- Added configuration readiness, publication guidance, and more consistent administration feedback.
- Added a cached, manual-release availability check in Help & Information for verified stable GitHub installation packages.

### Public form

- Added a responsive public-form layout, native recipient guidance, and accessible validation feedback.
- Added submission-progress feedback, duplicate-activation prevention, success confirmation, and safe recovery from eligible failures.

### Email

- Refined the UTF-8 plain-text email template with school-unit identity, clearer information hierarchy, and reply guidance.

### Documentation

- Updated the in-product Help and bilingual documentation, including harmonized Greek terminology.

## 1.0.0 - Initial stable release

- First stable SchoolContact release.
- Parent communication form with server-side recipient routing.
- School and staff administration, including dual destination addresses.
- Privacy, anti-spam, duplicate-submission, and rate-limit protections.
- Greek administration guide and local Docker development environment.
