const API = 'https://api.github.com';

function resolveToken(explicitToken) {
    const token = explicitToken || process.env.GITHUB_TOKEN || process.env.GH_TOKEN;

    if (!token) {
        throw new Error('No GitHub token available. Set GITHUB_TOKEN (or GH_TOKEN) in the MCP server environment, or pass `token` explicitly. The token needs the "actions:write" permission (or classic "repo"/"workflow" scope) on the target repository.');
    }

    return token;
}

async function githubRequest(token, method, path, body) {
    const response = await fetch(`${API}${path}`, {
        method,
        headers: {
            Authorization: `Bearer ${token}`,
            Accept: 'application/vnd.github+json',
            'X-GitHub-Api-Version': '2022-11-28',
            ...(body ? { 'Content-Type': 'application/json' } : {}),
        },
        body: body ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        const text = await response.text().catch(() => '');
        throw new Error(`GitHub API ${method} ${path} failed: ${response.status} ${response.statusText} ${text}`);
    }

    if (response.status === 204) {
        return null;
    }

    return response.json();
}

function sleep(ms) {
    return new Promise((r) => setTimeout(r, ms));
}

/**
 * Dispatches the klick-deploy `deploy.yml` GitHub Actions workflow for a
 * given branch/ref via `workflow_dispatch`. This is a REAL deployment: it
 * will run `dep deploy` against whichever hosts match the resolved
 * environment/selector, using the repository's configured SSH secrets.
 *
 * The dispatch endpoint returns no run id, so this makes a best-effort
 * attempt to locate the newly created run (a few seconds of polling) so the
 * caller gets something actionable back immediately; if it can't be found in
 * time, use `get_deploy_status` (or `list_deploy_runs`) shortly after.
 *
 * @param {object} params
 * @param {string} params.owner
 * @param {string} params.repo
 * @param {string} params.ref Branch (or tag) to dispatch the workflow against.
 * @param {string} [params.environment] Forwarded as the `environment` workflow input.
 * @param {string} [params.branchScope] Forwarded as the `branch-scope` workflow input.
 * @param {string} [params.selector] Forwarded as the `selector` workflow input.
 * @param {string} [params.workflowFile]
 * @param {string} [params.token]
 */
export async function triggerDeploy({
    owner,
    repo,
    ref,
    environment = '',
    branchScope = '',
    selector = 'all',
    workflowFile = 'deploy.yml',
    token,
}) {
    if (!owner || !repo || !ref) {
        throw new Error('`owner`, `repo`, and `ref` are all required.');
    }

    const resolvedToken = resolveToken(token);
    const dispatchedAt = new Date();

    await githubRequest(resolvedToken, 'POST', `/repos/${owner}/${repo}/actions/workflows/${workflowFile}/dispatches`, {
        ref,
        inputs: {
            environment,
            'branch-scope': branchScope,
            selector,
        },
    });

    // Best-effort: find the run this dispatch just created.
    for (let attempt = 0; attempt < 5; attempt++) {
        await sleep(2_000);

        const runs = await githubRequest(
            resolvedToken,
            'GET',
            `/repos/${owner}/${repo}/actions/workflows/${workflowFile}/runs?event=workflow_dispatch&branch=${encodeURIComponent(ref)}&per_page=5`
        );

        const match = runs?.workflow_runs?.find((run) => new Date(run.created_at) >= dispatchedAt);

        if (match) {
            return {
                dispatched: true,
                ref,
                environment,
                branchScope,
                run: {
                    id: match.id,
                    status: match.status,
                    conclusion: match.conclusion,
                    htmlUrl: match.html_url,
                },
            };
        }
    }

    return {
        dispatched: true,
        ref,
        environment,
        branchScope,
        run: null,
        note: 'Workflow dispatched, but the run could not be located yet. Call get_deploy_status shortly, or check the repository\'s Actions tab.',
    };
}

/**
 * Fetches the status of a specific GitHub Actions workflow run.
 */
export async function getDeployStatus({ owner, repo, runId, token }) {
    if (!owner || !repo || !runId) {
        throw new Error('`owner`, `repo`, and `runId` are all required.');
    }

    const resolvedToken = resolveToken(token);
    const run = await githubRequest(resolvedToken, 'GET', `/repos/${owner}/${repo}/actions/runs/${runId}`);

    return {
        id: run.id,
        status: run.status,
        conclusion: run.conclusion,
        headBranch: run.head_branch,
        htmlUrl: run.html_url,
        createdAt: run.created_at,
        updatedAt: run.updated_at,
    };
}
