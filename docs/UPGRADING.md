# Upgrading

## Table of contents

- [To 0.1.0](#to-010)
  - [First release](#first-release)
  - [Tables](#tables)
  - [Configuration](#configuration)
  - [Breaking changes](#breaking-changes)
- [Planned: to 0.2.0](#planned-to-020)

## To 0.1.0

### First release

0.1.0 is the first release of `nowo-tech/join-link-kit-bundle`: there is nothing to upgrade from. Follow
[INSTALLATION.md](INSTALLATION.md). A host that today joins people with its own invite code (a clear-text code, no
expiry, joining on GET) should issue links with the bundle, answer `410` on the old route for one release, then remove
it and drop the code column; old codes are not imported.

### Tables

Create `<prefix>join_link`, `<prefix>join_link_acceptance` and `<prefix>join_link_resource_lock` (default prefix
`nowo_`) with your migrations or the Doctrine schema tool on the entity manager of `doctrine.entity_manager`
([INSTALLATION.md](INSTALLATION.md#create-the-tables)). The bundle ships no migrations.

### Configuration

Everything is optional. Map who may manage links (`security.manage_roles`, your own checker or the `access_check`
event) and import the routes; see [CONFIGURATION.md](CONFIGURATION.md). `security.manage_roles` defaults to nobody.

### Breaking changes

None (first release). The public API is the set of ports, value objects, events, enums and exceptions under
`Nowo\JoinLinkKitBundle\Domain`, `JoinLinkOperations`, `AbstractJoinResourceProvider`, the console commands and the
contract test kit; 0.x minors may still change it, and every change will be listed here with the steps to follow.

## Planned: to 0.2.0

0.2.0 adds the manage UI, the JSON API v1 and the QR bridge behind new configuration keys (`ui`, `api`, `qr`) that are
off by default. The tables are not expected to change. This section is completed with the 0.2.0 release.
