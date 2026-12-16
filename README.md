# IndexPulse

[![TYPO3](https://img.shields.io/badge/TYPO3-14.3%20LTS-orange.svg)](https://typo3.org/)
[![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE)
[![Status](https://img.shields.io/badge/status-alpha-yellow.svg)](CHANGELOG.md)
[![CI](https://github.com/iTypo/index-pulse/actions/workflows/ci.yml/badge.svg)](https://github.com/iTypo/index-pulse/actions)

**Keep search engines informed about your TYPO3 website changes.**

IndexPulse is a free and open-source TYPO3 extension designed to
automatically notify participating search engines about new,
updated and deleted URLs using the IndexNow protocol.

## Development status

IndexPulse is currently under active development.



Manual URL submission is available via CLI. Automatic change detection and queue processing are available.

This alpha supports manual submissions and automatic queueing of page
and content changes. Start with dry-run mode enabled. Before going live,
review queued URLs and verify that the key file is publicly accessible.

## Features

### Available

- Native TYPO3 Site Sets integration
- Site-specific configuration
- Automatic IndexNow key generation
- Virtual key file using PSR-15 middleware
- CLI status command
- IndexNow API client
- Manual URL submission via CLI
- Batch submission of up to 10,000 URLs
- URL validation and duplicate removal
- Configurable HTTP timeout
- Site-specific dry-run mode
- Persistent database-backed submission queue
- Automatic page and content change detection
- URL slug change detection
- Previous and current URL tracking
- Configurable submission delay
- Duplicate URL prevention
- Automatic retries and error handling
- Queue management via CLI
- English and German translations
- Site selection and per-site queue management in the TYPO3 backend
- Submission history and dashboard charts for 7, 30 and 90 days
- Manual URL entry and import of pasted XML sitemap content
- Key file diagnostics and overdue queue warnings
- Configurable display time zone and localized timestamps

### Planned

- Optional EXT:news integration
- Multisite and multidomain support
- Multilingual URL handling
- Optional TYPO3 Scheduler integration

## Requirements

- TYPO3 CMS 14.3 LTS
- A PHP version supported by your TYPO3 installation

## Configuration

Add `itypo/index-pulse` to your existing site dependencies.

Enable IndexPulse in your site settings by setting
`indexPulse.enabled` to `true`.

IndexPulse is disabled by default.

## Command line

Display the current configuration and IndexNow key URLs:

    vendor/bin/typo3 indexpulse:status

## How IndexNow works

IndexNow allows website owners to notify participating search
engines when URLs are created, updated or deleted.

Submitting a URL does not guarantee indexing or ranking.

Learn more at [IndexNow.org](https://www.indexnow.org/).

## Contributing

Contributions, suggestions and bug reports are welcome.

Please read our [Contributing Guidelines](CONTRIBUTING.md).

## Security

Please read our [Security Policy](SECURITY.md).

## License

GNU General Public License version 2 or later.

See [LICENSE](LICENSE) for details.

## Author

**Roland Spiersch**

[internetagentur spiersch.com](https://www.spiersch.com/)

Developed for the TYPO3 community.
## Manual URL submission

Submit a single URL:

    vendor/bin/typo3 indexpulse:submit mysite https://example.com/

Submit multiple URLs:

    vendor/bin/typo3 indexpulse:submit mysite https://example.com/ https://example.com/news

Validate URLs without sending a request:

    vendor/bin/typo3 indexpulse:submit mysite https://example.com/ --dry-run

Replace `mysite` with your TYPO3 site identifier.

## Site settings

| Setting | Default | Description |
|---------|---------|-------------|
| indexPulse.enabled | false | Enable IndexPulse |
| indexPulse.dryRun | true | Prevent actual URL submissions |
| indexPulse.timeout | 10 | HTTP timeout in seconds (1–60) |

## Production configuration

To enable live submissions, configure your site settings:

    indexPulse.enabled: true
    indexPulse.dryRun: false
    indexPulse.timeout: 10

Ensure that the IndexNow key verification file is publicly accessible.

The --dry-run option always takes precedence over the site configuration.

## URL validation

- Only absolute URLs matching the configured site origin are accepted.
- Duplicate URLs are automatically removed.
- URLs containing fragments are rejected.
- Invalid URLs prevent the entire batch from being submitted.
- A maximum of 10,000 unique URLs is supported per request.

## Automatic change detection

IndexPulse can automatically detect changes to TYPO3 pages and
content elements using DataHandler hooks.

Changed URLs are added to a persistent submission queue.
No external HTTP requests are performed while editors save content.

Enable automatic change detection in your site settings:

    indexPulse.automatic: true

## Submission queue

IndexPulse provides a persistent database-backed submission queue
with duplicate prevention, delayed processing and retry handling.

| Setting | Default | Description |
|---------|---------|-------------|
| indexPulse.automatic | false | Automatic change detection |
| indexPulse.queue.enabled | true | Enable submission queue |
| indexPulse.queue.delay | 300 | Submission delay in seconds |
| indexPulse.queue.batchSize | 100 | Maximum URLs per batch |
| indexPulse.queue.maxRetries | 5 | Maximum retry attempts |
| indexPulse.queue.retryDelay | 900 | Retry delay in seconds |

### Add URLs to the queue

    vendor/bin/typo3 indexpulse:queue:add mysite https://example.com/

### Display queue statistics

    vendor/bin/typo3 indexpulse:queue:status mysite

### Preview pending submissions

    vendor/bin/typo3 indexpulse:queue:process mysite --dry-run

### Process the queue

    vendor/bin/typo3 indexpulse:queue:process mysite

### Cron configuration

Run the queue processor periodically to submit pending URLs.

A five-minute interval is recommended as a starting point.

    */5 * * * * /usr/bin/php /path/to/project/vendor/bin/typo3 indexpulse:queue:process mysite

Replace the PHP executable, project path and site identifier
with the appropriate values for your installation.

The TYPO3 Scheduler extension is not required.

## Backend module

Open **Sites → IndexPulse** as a TYPO3 administrator. Select the site
before adding URLs or changing queue entries.

| Tab | What you can do |
| --- | --- |
| Dashboard | Review queue size and URL attempts. Select a metric to inspect matching records. |
| Queue | Filter by state, mark waiting or failed entries as ready, or remove entries. |
| Submission history | Review individual requests, response times, HTTP status and URL paths. |
| Submit URLs | Enqueue absolute URLs or paste an XML sitemap with a `urlset` root. |
| Diagnostics | Check the key file and compare the latest preview and live queue runs. |

The queue count is a current snapshot. The other dashboard metrics count
URL attempts during the selected period, including retries. Each history
row represents one request, which can contain multiple URLs. HTTP 200
indicates receipt. HTTP 202 means key verification is pending. Neither
response guarantees indexing.

### Safe rollout

1. Enable IndexPulse for a site with an absolute domain-root base URL.
2. Keep `indexPulse.dryRun` enabled. Add a URL and preview the queue.
3. In Diagnostics, check the key file. The optional server-side check uses
   PHP cURL and DNS functions, sends no credentials and follows no redirects.
   A successful local check cannot confirm access from IndexNow.
4. Remove any test entries before disabling dry-run mode. Existing queued
   entries remain eligible for processing when live mode is enabled.
5. Schedule the queue processor separately for each site.

The backend accepts up to 10,000 unique URLs and 2 MB of input. Paste the
XML itself, not a sitemap URL or sitemap index. URLs must match the site
scheme and host. Backend submissions enter the queue even in test mode.

### Monitoring and local time

| Site setting | Default | Purpose |
| --- | --- | --- |
| `indexPulse.timeZone` | System default | Time zone for backend timestamps, chart days and history filters |
| `indexPulse.queue.warnAfterMinutes` | 15 | Warn about overdue work without a recent live run. Set to 0 to disable. |

Example site settings for Central European time:

    indexPulse.timeZone: Europe/Berlin
    indexPulse.queue.warnAfterMinutes: 15

A queue run timestamp records command completion, including manual and
empty runs. A preview updates its own timestamp without creating submission
history. The overdue warning is suppressed in dry-run mode.

### Submission history CLI

Replace `mysite` with the TYPO3 site identifier. CLI timestamps use UTC.

    vendor/bin/typo3 indexpulse:log mysite
    vendor/bin/typo3 indexpulse:log mysite --limit=50 --paths

History stores paths without query strings. The queue retains full URLs
while processing is pending. Avoid submitting URLs containing secrets.

The following command permanently removes history older than 90 days
for the selected site. It leaves queue entries unchanged.

    vendor/bin/typo3 indexpulse:log mysite --prune-days=90
