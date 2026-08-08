#!/usr/bin/env node
import { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import { StdioServerTransport } from '@modelcontextprotocol/sdk/server/stdio.js';
import { z } from 'zod';
import { listHosts, validateDeployConfig } from './lib/deployConfig.mjs';
import { resolveEnvironment } from './lib/environment.mjs';
import { previewBranchScope } from './lib/branchScope.mjs';
import { triggerDeploy, getDeployStatus } from './lib/github.mjs';

const server = new McpServer({ name: 'klick-deploy', version: '1.0.0' });

function textResult(value) {
    return { content: [{ type: 'text', text: typeof value === 'string' ? value : JSON.stringify(value, null, 2) }] };
}

function errorResult(error) {
    return { content: [{ type: 'text', text: `Error: ${error.message}` }], isError: true };
}

server.registerTool(
    'list_hosts',
    {
        title: 'List deploy.yml hosts',
        description: "Lists hosts declared in a klick-deploy deploy.yml file matching a selector (e.g. \"env=production\", \"type=cpanel&db=mysql\", or \"all\"). Read-only. Mirrors the actions/list-hosts selector.awk matching rules.",
        inputSchema: {
            deployFile: z.string().default('deploy.yml').describe('Path to the deploy.yml file, relative to the repository root.'),
            selector: z.string().default('all').describe('Selector string, e.g. "env=unstable&type=cpanel". "all" matches every host.'),
            labels: z.array(z.string()).default([]).describe('Label names to include in each result entry (e.g. ["env", "name", "runner"]).'),
        },
    },
    async ({ deployFile, selector, labels }) => {
        try {
            return textResult(listHosts({ deployFile, selector, labels }));
        } catch (error) {
            return errorResult(error);
        }
    }
);

server.registerTool(
    'validate_deploy_config',
    {
        title: 'Validate deploy.yml',
        description: 'Checks every host entry in a deploy.yml file for common configuration mistakes (missing hostname/deploy_path/remote_user, malformed secrets, cPanel aliases that are not usable as a subdomain, missing env label). Read-only.',
        inputSchema: {
            deployFile: z.string().default('deploy.yml').describe('Path to the deploy.yml file, relative to the repository root.'),
        },
    },
    async ({ deployFile }) => {
        try {
            return textResult(validateDeployConfig({ deployFile }));
        } catch (error) {
            return errorResult(error);
        }
    }
);

server.registerTool(
    'resolve_environment',
    {
        title: 'Resolve deploy environment for a ref',
        description: 'Given a branch or tag name, explains which environment (production/staging/unstable) it would deploy to and why, mirroring the exact rules in actions/run-deployer and actions/list-hosts. Read-only — does not require repository access.',
        inputSchema: {
            ref: z.string().describe('Branch or tag name, e.g. "main", "release/2.0", "v1.2.3", "v1.2.3-rc.1", or an arbitrary feature branch name.'),
            eventType: z
                .enum(['push', 'pull_request_ready_for_review', 'workflow_dispatch'])
                .default('push')
                .describe('Which GitHub event would carry this ref. Use "pull_request_ready_for_review" to check what happens when a PR from this branch is marked ready for review (or gets a new commit while already ready).'),
        },
    },
    async ({ ref, eventType }) => {
        try {
            return textResult(resolveEnvironment({ ref, eventType }));
        } catch (error) {
            return errorResult(error);
        }
    }
);

server.registerTool(
    'preview_branch_scope',
    {
        title: 'Preview a per-branch preview deployment',
        description: 'Shows the exact subdomain alias, deploy_path, and database-naming that a per-branch preview deployment (--branch-scope) would use for a given host + branch, WITHOUT touching cPanel, SSH, or DNS. Delegates the string derivation to the real Deployer recipe code (branchScopeSlug/getRootDomain/getSubDomain via PHP), so the preview can never drift from what `cpanel:branch_scope` actually does at deploy time. Requires a `php` binary on PATH. Read-only.',
        inputSchema: {
            deployFile: z.string().default('deploy.yml').describe('Path to the deploy.yml file, relative to the repository root.'),
            host: z.string().describe('The base/template host alias from deploy.yml (e.g. "taskadabra-alpha.perspikapps.fr"), not the branch-scoped alias.'),
            branch: z.string().describe('Branch name to preview a scope for, e.g. the PR\'s head branch.'),
        },
    },
    async ({ deployFile, host, branch }) => {
        try {
            return textResult(await previewBranchScope({ deployFile, host, branch }));
        } catch (error) {
            return errorResult(error);
        }
    }
);

server.registerTool(
    'trigger_deploy',
    {
        title: 'Trigger a real deployment',
        description: 'Dispatches the klick-deploy "Deploy" GitHub Actions workflow (workflow_dispatch) for a given branch. THIS RUNS A REAL DEPLOYMENT against whichever hosts match the resolved environment/selector, using the repository\'s configured SSH secrets — confirm with the user before calling this. Requires a GitHub token (GITHUB_TOKEN/GH_TOKEN env var, or the `token` argument) with permission to trigger workflows on the target repository.',
        inputSchema: {
            owner: z.string().describe('Repository owner, e.g. "perspikapps".'),
            repo: z.string().describe('Repository name, e.g. "flekskit".'),
            ref: z.string().describe('Branch (or tag) to check out and deploy.'),
            environment: z.string().default('').describe('Environment to deploy to (e.g. "unstable", "staging", "production"). Leave empty to auto-detect from `ref` (main/release/tag only — an arbitrary branch requires this to be set explicitly).'),
            branchScope: z.string().default('').describe('Branch name to use for an isolated per-branch preview (only meaningful with environment="unstable"). Usually the same value as `ref`.'),
            selector: z.string().default('all').describe('Additional host selector criteria, e.g. "name=Taskadabra".'),
            workflowFile: z.string().default('deploy.yml').describe('Workflow file name to dispatch.'),
            token: z.string().optional().describe('GitHub token. Defaults to the GITHUB_TOKEN/GH_TOKEN environment variable.'),
        },
    },
    async ({ owner, repo, ref, environment, branchScope, selector, workflowFile, token }) => {
        try {
            return textResult(await triggerDeploy({ owner, repo, ref, environment, branchScope, selector, workflowFile, token }));
        } catch (error) {
            return errorResult(error);
        }
    }
);

server.registerTool(
    'get_deploy_status',
    {
        title: 'Get deployment run status',
        description: 'Fetches the status/conclusion of a GitHub Actions workflow run (typically one returned by trigger_deploy). Read-only.',
        inputSchema: {
            owner: z.string().describe('Repository owner.'),
            repo: z.string().describe('Repository name.'),
            runId: z.union([z.string(), z.number()]).describe('The workflow run id.'),
            token: z.string().optional().describe('GitHub token. Defaults to the GITHUB_TOKEN/GH_TOKEN environment variable.'),
        },
    },
    async ({ owner, repo, runId, token }) => {
        try {
            return textResult(await getDeployStatus({ owner, repo, runId, token }));
        } catch (error) {
            return errorResult(error);
        }
    }
);

async function main() {
    const transport = new StdioServerTransport();
    await server.connect(transport);
}

main().catch((error) => {
    console.error('klick-deploy MCP server failed to start:', error);
    process.exit(1);
});
