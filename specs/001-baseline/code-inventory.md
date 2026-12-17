# Code inventory — 100% traceability

**Baseline spec**: [`spec.md`](spec.md)  
**Package**: `nowo-tech/join-link-kit-bundle`  
**Last audited**: 2026-12-17 (0.1.0 + host-adoption fix c44738c, `main`)

Scope: every file under `src/` (PHP classes, interfaces and enums, the Doctrine XML mappings, the Twig template, the
translation catalogues; `src/Testing` ships with the package and counts as production). Audit command:
`find src -type f | wc -l` → **131**. Requirement IDs are defined in [`spec.md`](spec.md#functional-requirements).

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `src/Application/ConfiguredJoinLinkSettingsProvider.php` | Bundle and DI | FR-BUNDLE-001, FR-SETTINGS-001 |
| `src/Application/JoinLinkKitSettingsProviderInterface.php` | Bundle and DI | FR-SETTINGS-001 |
| `src/Application/JoinLinkOperations.php` | Operations | FR-ISSUE-001, FR-ACCEPT-001, FR-CONC-001, FR-RETENTION-001, FR-PRIVACY-001 |
| `src/Application/JoinLinkSettings.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002, FR-SETTINGS-001 |
| `src/Application/LandingPath.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Application/ProviderRegistry.php` | Provider SPI | FR-PROVIDER-001 |
| `src/Application/ResourceTypeSettings.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Application/TokenFactory.php` | Token | FR-TOKEN-001 |
| `src/Bridge/AuditKit/AuditKitJoinLinkAuditSink.php` | Audit | FR-AUDIT-001 |
| `src/Bridge/AuthKit/AuthKitRegistrationAvailability.php` | AuthKit | FR-AUTH-001 |
| `src/Bridge/Monolog/RedactJoinTokensProcessor.php` | Token | FR-TOKEN-001 |
| `src/Bridge/Scheduler/JoinLinkPurgeSchedule.php` | Retention | FR-RETENTION-001 |
| `src/Bridge/Scheduler/PurgeJoinLinks.php` | Retention | FR-RETENTION-001 |
| `src/Bridge/Scheduler/PurgeJoinLinksHandler.php` | Retention | FR-RETENTION-001 |
| `src/Domain/Audit/JoinLinkAuditRecord.php` | Audit | FR-AUDIT-001 |
| `src/Domain/Event/JoinLinkAcceptedEvent.php` | Audit | FR-AUDIT-001 |
| `src/Domain/Event/JoinLinkIssuedEvent.php` | Audit | FR-AUDIT-001 |
| `src/Domain/Event/JoinLinkRefusedEvent.php` | Audit | FR-AUDIT-001 |
| `src/Domain/Event/JoinLinkRevokedEvent.php` | Audit | FR-AUDIT-001 |
| `src/Domain/Event/JoinLinkRotatedEvent.php` | Audit | FR-AUDIT-001 |
| `src/Domain/Event/JoinLinksPurgedEvent.php` | Audit | FR-AUDIT-001 |
| `src/Domain/Exception/AccessDeniedException.php` | Access | FR-ISSUE-001, FR-ACCEPT-001 |
| `src/Domain/Exception/AuthenticationRequiredException.php` | Access | FR-ISSUE-001, FR-ACCEPT-001 |
| `src/Domain/Exception/InvalidIssueRequestException.php` | Issue | FR-ISSUE-001 |
| `src/Domain/Exception/InvalidValueException.php` | Domain model | FR-MODEL-001 |
| `src/Domain/Exception/JoinLinkExhaustedException.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Exception/JoinLinkExpiredException.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Exception/JoinLinkGoneException.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Exception/JoinLinkKitException.php` | Domain model | FR-MODEL-001 |
| `src/Domain/Exception/JoinLinkNotFoundException.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Exception/JoinLinkRevokedException.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Exception/JoinRateLimitedException.php` | Rate limits | FR-RATE-001 |
| `src/Domain/Exception/JoinRefusedException.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Exception/TooManyOpenLinksException.php` | Issue | FR-ISSUE-001 |
| `src/Domain/Link/AcceptOutcome.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Link/AcceptanceRecord.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Link/AcceptanceState.php` | Accept | FR-ACCEPT-001, FR-CONC-001 |
| `src/Domain/Link/ActorExport.php` | Privacy | FR-PRIVACY-001 |
| `src/Domain/Link/GrantMode.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Link/IssueRequest.php` | Issue | FR-ISSUE-001 |
| `src/Domain/Link/IssuedJoinLink.php` | Issue | FR-ISSUE-001 |
| `src/Domain/Link/JoinGrantResult.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Link/JoinLinkSnapshot.php` | Issue | FR-ISSUE-001 |
| `src/Domain/Link/JoinLinkStatus.php` | Issue | FR-ISSUE-001 |
| `src/Domain/Link/JoinPreview.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Link/JoinPreviewView.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Link/JoinResult.php` | Accept | FR-ACCEPT-001 |
| `src/Domain/Link/LinkPage.php` | Issue | FR-ISSUE-001 |
| `src/Domain/Link/RevokeReason.php` | Issue | FR-ISSUE-001 |
| `src/Domain/Link/StoredJoinLink.php` | Issue | FR-ISSUE-001 |
| `src/Domain/Model/ActorRef.php` | Domain model | FR-MODEL-001 |
| `src/Domain/Model/ClientKey.php` | Rate limits | FR-RATE-001 |
| `src/Domain/Model/ExactText.php` | Domain model | FR-MODEL-001 |
| `src/Domain/Model/GrantRole.php` | Domain model | FR-MODEL-001 |
| `src/Domain/Model/JoinLinkId.php` | Domain model | FR-MODEL-001 |
| `src/Domain/Model/JoinToken.php` | Token | FR-TOKEN-001 |
| `src/Domain/Model/LinkLabel.php` | Domain model | FR-MODEL-001 |
| `src/Domain/Model/PresentedToken.php` | Token | FR-TOKEN-001 |
| `src/Domain/Model/ResourceId.php` | Domain model | FR-MODEL-001 |
| `src/Domain/Model/ResourceRef.php` | Domain model | FR-MODEL-001 |
| `src/Domain/Model/ResourceType.php` | Domain model | FR-MODEL-001 |
| `src/Domain/Model/TokenHash.php` | Token | FR-TOKEN-001 |
| `src/Domain/Model/TokenHint.php` | Token | FR-TOKEN-001 |
| `src/Domain/Port/IdGeneratorInterface.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Domain/Port/JoinAccessGateInterface.php` | Access | FR-ISSUE-001, FR-ACCEPT-001 |
| `src/Domain/Port/JoinActorResolverInterface.php` | Access | FR-ISSUE-001, FR-ACCEPT-001 |
| `src/Domain/Port/JoinLinkAccessCheckerInterface.php` | Access | FR-ISSUE-001, FR-ACCEPT-001 |
| `src/Domain/Port/JoinLinkAuditSinkInterface.php` | Audit | FR-AUDIT-001 |
| `src/Domain/Port/JoinLinkStoreInterface.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Domain/Port/JoinRateLimiterInterface.php` | Rate limits | FR-RATE-001 |
| `src/Domain/Port/JoinRegistrationAvailabilityInterface.php` | AuthKit | FR-AUTH-001 |
| `src/Domain/Port/JoinResourceProviderInterface.php` | Provider SPI | FR-PROVIDER-001 |
| `src/Domain/Port/JoinUrlGeneratorInterface.php` | Web pages | FR-WEB-001 |
| `src/Domain/Port/WriteRunnerInterface.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Domain/Provider/AbstractJoinResourceProvider.php` | Provider SPI | FR-PROVIDER-001 |
| `src/Infrastructure/Dbal/DbalJoinLinkStore.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Infrastructure/Dbal/DbalSql.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Infrastructure/Dbal/DbalWriteRunner.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Infrastructure/Dbal/TableNames.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Infrastructure/Doctrine/Entity/JoinLink.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Infrastructure/Doctrine/Entity/JoinLinkAcceptance.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Infrastructure/Doctrine/Entity/JoinLinkResourceLock.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Infrastructure/Doctrine/SchemaMetadataListener.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Infrastructure/Support/NullJoinUrlGenerator.php` | Web pages | FR-WEB-001 |
| `src/Infrastructure/Support/PsrLogAuditSink.php` | Audit | FR-AUDIT-001 |
| `src/Infrastructure/Support/SymfonyJoinRateLimiter.php` | Rate limits | FR-RATE-001 |
| `src/Infrastructure/Support/UuidV7IdGenerator.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Infrastructure/Symfony/Attribute/AsJoinResourceProvider.php` | Provider SPI | FR-PROVIDER-001 |
| `src/Infrastructure/Symfony/Command/ActorForgetCommand.php` | Privacy | FR-PRIVACY-001 |
| `src/Infrastructure/Symfony/Command/ListCommand.php` | Retention / console | FR-RETENTION-001, FR-ISSUE-001 |
| `src/Infrastructure/Symfony/Command/PurgeCommand.php` | Retention / console | FR-RETENTION-001, FR-ISSUE-001 |
| `src/Infrastructure/Symfony/Controller/JoinPageController.php` | Web pages | FR-WEB-001 |
| `src/Infrastructure/Symfony/DependencyInjection/Compiler/CsrfProtectionPass.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/DependencyInjection/Compiler/ResourceProviderPass.php` | Provider SPI | FR-PROVIDER-001 |
| `src/Infrastructure/Symfony/DependencyInjection/ConfigurationTree.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/DependencyInjection/Requirement.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/DependencyInjection/ServiceDefinitions.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/Event/JoinLinkAccessCheckEvent.php` | Access | FR-ISSUE-001, FR-ACCEPT-001 |
| `src/Infrastructure/Symfony/Event/JoinLinkEvents.php` | Access | FR-ISSUE-001, FR-ACCEPT-001 |
| `src/Infrastructure/Symfony/Form/FormProfile.php` | Web pages | FR-WEB-001 |
| `src/Infrastructure/Symfony/Form/JoinAcceptType.php` | Web pages | FR-WEB-001 |
| `src/Infrastructure/Symfony/Routing/JoinLinkRouteLoader.php` | Web pages | FR-WEB-001 |
| `src/Infrastructure/Symfony/Security/AllowAllJoinLinkAccessChecker.php` | Access | FR-ISSUE-001, FR-ACCEPT-001 |
| `src/Infrastructure/Symfony/Security/ConfigurableJoinLinkAccessChecker.php` | Access | FR-ISSUE-001, FR-ACCEPT-001 |
| `src/Infrastructure/Symfony/Security/JoinLinkGuard.php` | Access | FR-ISSUE-001, FR-ACCEPT-001 |
| `src/Infrastructure/Symfony/Security/OpenRegistrationAvailability.php` | Access | FR-ISSUE-001, FR-ACCEPT-001 |
| `src/Infrastructure/Symfony/Security/SecurityActorResolver.php` | Access | FR-ISSUE-001, FR-ACCEPT-001 |
| `src/Infrastructure/Symfony/Twig/JoinLinkTwigExtension.php` | Web pages | FR-WEB-001 |
| `src/Infrastructure/Symfony/Web/ClientKeyFactory.php` | Rate limits | FR-RATE-001 |
| `src/Infrastructure/Symfony/Web/JoinClientKeyFactoryInterface.php` | Rate limits (public client key, 0.1.1) | FR-RATE-001 |
| `src/Infrastructure/Symfony/Web/PendingJoin.php` | Web pages | FR-WEB-001 |
| `src/Infrastructure/Symfony/Web/PendingJoinStore.php` | Web pages | FR-WEB-001 |
| `src/Infrastructure/Symfony/Web/RouterJoinUrlGenerator.php` | Web pages | FR-WEB-001 |
| `src/Infrastructure/Symfony/Web/SecurityHeaders.php` | Web pages | FR-WEB-001 |
| `src/Infrastructure/Symfony/Web/WebOptions.php` | Web pages | FR-WEB-001 |
| `src/NowoJoinLinkKitBundle.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Resources/config/doctrine/JoinLink.orm.xml` | Storage | FR-STORAGE-001 |
| `src/Resources/config/doctrine/JoinLinkAcceptance.orm.xml` | Storage | FR-STORAGE-001 |
| `src/Resources/config/doctrine/JoinLinkResourceLock.orm.xml` | Storage | FR-STORAGE-001 |
| `src/Resources/translations/NowoJoinLinkKitBundle.ca.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoJoinLinkKitBundle.de.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoJoinLinkKitBundle.en.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoJoinLinkKitBundle.es.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoJoinLinkKitBundle.eu.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoJoinLinkKitBundle.fr.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoJoinLinkKitBundle.gl.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoJoinLinkKitBundle.it.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoJoinLinkKitBundle.nl.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoJoinLinkKitBundle.pt.yaml` | I18n | FR-I18N-001 |
| `src/Resources/views/join.html.twig` | Web pages | FR-WEB-001 |
| `src/Testing/JoinResourceProviderContractTestCase.php` | Contract test kit | FR-TESTKIT-001 |

| Total production sources | 131 / 131 |
| --- | --- |
