# Changelog

All notable changes to IndexPulse will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.0-beta.1] - 2026-12-16

### Added

- Site setup checklist and optional EXT:news URL preview.
- Automatic capture of news detail and list URLs when configured.
- Regression tests for site isolation, routing failures and overlapping record changes.

- Initial TYPO3 extension structure.
- TYPO3 14.3 LTS support.
- Composer integration.
- Native TYPO3 Site Set.
- Site-specific configuration.
- Automatic IndexNow key generation.
- PSR-15 middleware for virtual key file delivery.
- CLI command `indexpulse:status`.
- English and German language files.
- Initial key generation test.
- GitHub Actions workflow.
- IndexNow API client using TYPO3 RequestFactory.
- Manual URL submission via CLI.
- Batch submission support for up to 10,000 URLs.
- Site-specific dry-run mode enabled by default.
- Configurable HTTP timeout.
- URL validation and duplicate removal.
- Structured API response handling.
- Automated submission validation tests.
- Persistent database-backed submission queue.
- Site-specific queue configuration.
- Automatic duplicate prevention.
- Configurable submission delay and batch size.
- Retry handling for temporary submission failures.
- Processing leases for concurrent queue workers.
- CLI commands for queue management.
- Automatic page and content change detection.
- Detection of URL slug changes.
- Previous and current URL tracking.
- Page visibility and access restriction checks.
- Workspace filtering.
- Queue and visibility tests.
- Administrator dashboard with site selection and 7, 30 and 90-day charts.
- Queue filters, retry controls and removal confirmation.
- Submission history with response times, HTTP status and URL paths.
- CLI history inspection and site-specific retention cleanup.
- Manual URL entry and pasted XML sitemap import.
- Anonymous key file diagnostics and separate preview and live run timestamps.
- Configurable overdue queue warnings and local calendar days.
- English and German backend labels and custom SVG module icon.
- Tests for history, dashboard data, diagnostics and daylight saving transitions.
