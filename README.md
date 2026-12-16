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

Manual URL submission is available via CLI. Automatic submission is under development.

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
- English and German translations

### Planned

- Automatic URL submission
- Page creation, modification and deletion detection
- Content element change detection
- Optional EXT:news integration
- Multisite and multidomain support
- Multilingual URL handling
- Persistent submission queue
- Duplicate URL prevention
- Automatic retries and error handling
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
