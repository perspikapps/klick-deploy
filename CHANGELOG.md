<!-- @format -->

# Changelog

All notable changes to `klick-deploy` will be documented in this file.

## [Unreleased]

### Added

- **Per-Branch Preview Deployments**: New `--branch-scope=<branch-name>` Deployer option (and `branch-scope` GitHub Action input) derives an isolated alias, `deploy_path`, and database name for a branch, so concurrent PRs no longer share a single "alpha" host/database. Pull request reviews now deploy each branch to its own preview subdomain automatically.
    - New task `cpanel:branch_scope` (`src/tasks/cpanel/cpanel_branch_scope.php`), hooked before `deploy:info` so every later task sees the scoped alias/deploy_path.
    - New pure helper `branchScopeSlug()` (`src/tasks/helpers.php`): deterministic, length-bounded, collision-resistant slug derived from a branch name.
    - `resolveCpanelDatabaseName()` (`src/tasks/cpanel/cpanel_database.php`) now suffixes the database/user name with the scope, and fails clearly instead of silently truncating if the result would exceed cPanel's 64 character limit.
- **Automatic Teardown**: New `dep cpanel:teardown` task (`src/tasks/cpanel/cpanel_teardown.php`) and `actions/teardown` GitHub Action remove a per-branch preview's subdomain, database, mail account, and deploy_path when its PR closes. Refuses to run without `--branch-scope`, and tolerates already-missing resources. New `.github/workflows/deploy-teardown.yml` (and `dist/.github/workflows/teardown.yml` template) trigger it on `pull_request: closed`.
- **On-demand deploys**: `deploy.yml` now also accepts `workflow_dispatch` (`environment`/`branch-scope`/`selector` inputs) for triggering a deployment for an arbitrary branch without pushing to `main`/`release/*` or requesting a PR review.
- **MCP server**: New `mcp/` Node/stdio Model Context Protocol server exposing `list_hosts`, `validate_deploy_config`, `resolve_environment`, `preview_branch_scope` (read-only), and `trigger_deploy`/`get_deploy_status` (dispatches/monitors the real GitHub Actions deploy workflow). See `mcp/README.md`.
- **PR deployment comments**: New `deploy:report_url` task prints the deployed `https://<alias>` URL, captured by `actions/run-deployer` as a `deploy-url` output and bubbled through `actions/deploy`. New `actions/comment-deploy-url` action creates or updates a PR comment linking to it after a successful `pull_request`-triggered deploy.
- **`klick-deploy` skill**: A companion Claude Code skill documenting this package, per-branch preview deployments, teardown, and the MCP server.
- **Automatic Crontab Management**: Added support for automatic crontab job configuration using Deployer's crontab contrib package
    - `php artisan queue:restart` scheduled every hour to prevent memory leaks
    - `php artisan schedule:run` scheduled every minute for Laravel's task scheduler
    - Crontab setup runs automatically just before deployment unlock
    - Jobs are properly configured to use the current deployment path
- New platform task `platform:crontab` for manual crontab configuration
- New platform task `platform:crontab:remove` for cleaning up crontab jobs

### Fixed

- **`actions/run-deployer`**: the deployer command previously ran under 4 mutually-exclusive `if:` steps that only covered `pull_request review_requested`, `release/*` branches, and tags — pushes to `main`, and any `workflow_dispatch`-triggered run (including `actions/unlock`), matched none of them, so `dep` silently never executed. Replaced with one target-resolution step + a single unconditional run step covering every trigger, including a `dep=deploy`-only fallback that checks out whatever branch a `workflow_dispatch` run was dispatched against.
- `resolveHostSecrets()` (`src/tasks/set_env.php`) now throws a distinct `Invalid %env() reference` error for Symfony-style `%env(...)%` values instead of the generic `Invalid %VAR% reference` message, matching the (previously failing) expectation already encoded in `tests/Unit/KlickDeployHostSecretsTest.php`.
- New `phpstan.neon` (in this package, included by a 2-line pointer at the monorepo root — PHPStan only auto-discovers config in the directory it's run from) sets `level: 0` and excludes `src/*` (both `main.php` and everything under `tasks/`), `tests/*`, and `mcp/lib/branch-scope-bridge.php` from static analysis. All of them call Deployer's own dynamically-loaded global functions (`get`, `set`, `task`, `input`, `warning`, `branchScopeSlug`, ...), which aren't resolvable through PHPStan's normal PSR-4/autoload-based symbol discovery — every call site reported as `Function X not found` regardless of correctness. Left unaddressed, this also crashed the CI job outright: the findings' raw text corrupted `$GITHUB_OUTPUT` via a bug in `tomgrv/actions/run-phpstan`'s output handling. The explicit `level: 0` is required too — once *any* config file is discovered, PHPStan stops applying its own bare-CLI default ruleset, and an unleveled config analyses with zero rules ("No rules detected"), producing no output at all and making `reviewdog` fail with `parse error: EOF`.
- Moved `tests/Unit/KlickDeployBranchScopeTest.php` and `tests/Unit/KlickDeployHostSecretsTest.php` from the monorepo root into this package's own `tests/Unit/` (matching every other FleksKit package, and this package's own `composer.json` `autoload-dev`, which already pointed at a package-local `tests/` that didn't exist yet). Root-level tests would have been left behind if this package is ever split into its own repository. Added a `KlickDeploy` testsuite to the root `phpunit.xml` (alongside the existing `SynoPkgHub` module entry) so the monorepo's test runner still discovers them.

### Changed

- **`cpanel:teardown`**: removing the preview subdomain now uses cPanel API 2 (`SubDomain::delsubdomain` via new `api2()` helper, `src/tasks/cpanel.php`) instead of UAPI, since `SubDomain::delsubdomain` is unreliable through UAPI on some cPanel builds. The rest of teardown (database, mail account, `deploy_path` removal) is unchanged.
- **`actions/run-deployer`** now delegates PHP version/extension detection, `shivammathur/setup-php`, and `ramsey/composer-install` to [`tomgrv/actions/setup-php`](https://github.com/tomgrv/actions/tree/main/setup-php) instead of a hand-rolled "is PHP/vendor already present" check plus its own copies of those steps (one of which, `php-version`, was a dead input — declared nowhere, so always empty). The action is now self-sufficient: callers no longer need to set PHP up themselves before invoking it. `.github/workflows/deploy.yml` (and the `dist/` template) do the same for their own pre-build PHP setup, for the same reason.
- Updated platform.php to include crontab task file
- Enhanced documentation with crontab features
- Production and staging deployments now keep only 1 previous release (`keep_releases`, `src/main.php`) instead of 2, reducing disk usage on cPanel hosts. Unstable (preview) deployments continue to keep none.

## [1.0.0] - Initial Release

### Features

- Initial klick-deploy package with URL-based deployment configuration
- Support for Laravel deployment strategies
- cPanel integration tasks
- Platform management tasks
- Module activation/deactivation support
- Asset upload functionality
- Environment variable management
- Version setting capabilities
