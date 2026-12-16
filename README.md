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

The current alpha version provides the configuration foundation,
automatic key generation and a key verification endpoint.

Manual URL submission is available via CLI. Automatic change detection and queue processing are available.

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

### Planned

- Optional EXT:news integration
- Multisite and multidomain support
- Multilingual URL handling
- Backend dashboard
- Submission history
- XML sitemap submission
- CLI commands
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
