<!-- @format -->

# klick-deploy MCP server

A [Model Context Protocol](https://modelcontextprotocol.io) server that lets an AI agent (Claude Code, Claude Desktop, or any MCP client) reason about and drive a `klick-deploy`-powered deployment pipeline: which environment a branch maps to, what a per-branch preview deployment would be named, whether `deploy.yml` is configured correctly, and — with a token — actually kicking off a deployment.

See the `klick-deploy` skill (`.agents/skills/klick-deploy/SKILL.md`) for how an agent is expected to use these tools together.

## Tools

| Tool                     | Read-only? | Description                                                                                        |
| ------------------------ | :--------: | --------------------------------------------------------------------------------------------------- |
| `list_hosts`              |     ✅     | Lists hosts from a `deploy.yml` file matching a selector.                                            |
| `validate_deploy_config`  |     ✅     | Checks a `deploy.yml` file for common mistakes (missing fields, bad secrets, non-subdomain cPanel aliases). |
| `resolve_environment`     |     ✅     | Explains which environment a branch/tag would deploy to, and why.                                    |
| `preview_branch_scope`    |     ✅     | Shows the exact alias/deploy_path/database a per-branch preview would use, without touching cPanel.  |
| `trigger_deploy`          |     ❌     | **Dispatches a real deployment** via the GitHub Actions `deploy.yml` workflow.                        |
| `get_deploy_status`       |     ✅     | Fetches the status of a workflow run (e.g. one started by `trigger_deploy`).                          |

`preview_branch_scope` requires a `php` binary on `PATH` — it shells out to `lib/branch-scope-bridge.php`, which loads the actual `branchScopeSlug()`/`getRootDomain()`/`getSubDomain()` functions from `../src/tasks/helpers.php` and `../src/tasks/cpanel.php` (with Deployer's task/option/hook functions stubbed as no-ops) so the preview can never drift from what a real `dep deploy --branch-scope=<branch>` run does. No SSH or cPanel credentials are involved.

`trigger_deploy` and `get_deploy_status` need a GitHub token with permission to dispatch/read Actions workflow runs on the target repository, via the `GITHUB_TOKEN` (or `GH_TOKEN`) environment variable, or a `token` tool argument.

## Setup

Install the package's dependencies (from the repository root, since this package is an npm workspace member):

```bash
npm install
```

### Claude Code

```bash
claude mcp add klick-deploy -- node packages/perspikapps/klick-deploy/mcp/server.mjs
```

Or add it to `.mcp.json`:

```json
{
    "mcpServers": {
        "klick-deploy": {
            "command": "node",
            "args": ["packages/perspikapps/klick-deploy/mcp/server.mjs"],
            "env": {
                "GITHUB_TOKEN": "<token with repo Actions read/write>"
            }
        }
    }
}
```

### Claude Desktop / any stdio MCP client

Point the client's server config at:

```json
{
    "command": "node",
    "args": ["/absolute/path/to/packages/perspikapps/klick-deploy/mcp/server.mjs"],
    "env": { "GITHUB_TOKEN": "<token>" }
}
```

All read-only tools resolve `deploy.yml` paths relative to the MCP server's working directory — point the client's `cwd` (or pass an absolute `deployFile`) at the repository that has the `deploy.yml` you want to inspect.

## Safety

`trigger_deploy` runs a **real deployment** against whichever hosts match the resolved environment/selector, using the target repository's configured SSH secrets. Treat it like any other write action: confirm the branch, environment, and selector with the user before calling it.
