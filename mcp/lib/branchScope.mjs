import { execFile } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { loadDeployConfig } from './deployConfig.mjs';

const __dirname = dirname(fileURLToPath(import.meta.url));
const BRIDGE = resolve(__dirname, 'branch-scope-bridge.php');

function runBridge(alias, deployPath, branch) {
    return new Promise((resolvePromise, reject) => {
        execFile('php', [BRIDGE, alias, deployPath, branch], { timeout: 10_000 }, (error, stdout, stderr) => {
            if (error) {
                reject(new Error(stderr.trim() || error.message));
                return;
            }

            try {
                resolvePromise(JSON.parse(stdout));
            } catch {
                reject(new Error(`Unexpected output from branch-scope-bridge.php: ${stdout}`));
            }
        });
    });
}

/**
 * Previews the alias/deploy_path/database name a per-branch preview
 * deployment would produce for a given host, WITHOUT touching cPanel or SSH.
 * Delegates the actual string derivation to the real PHP recipe code
 * (branch-scope-bridge.php) so this preview can never drift from what a real
 * `dep deploy --branch-scope=<branch>` run would actually do.
 *
 * @param {object} params
 * @param {string} [params.deployFile]
 * @param {string} params.host The host alias as configured in deploy.yml (the base/template host, e.g. "taskadabra-alpha.perspikapps.fr").
 * @param {string} params.branch Branch name to preview a scope for.
 */
export async function previewBranchScope({ deployFile = 'deploy.yml', host, branch }) {
    if (!host) {
        throw new Error('`host` is required (a host alias from deploy.yml).');
    }

    if (!branch) {
        throw new Error('`branch` is required.');
    }

    const { hosts } = loadDeployConfig(deployFile);
    const hostConfig = hosts[host];

    if (!hostConfig) {
        throw new Error(`Host [${host}] was not found in ${deployFile}.`);
    }

    if (hostConfig.labels?.type !== 'cpanel') {
        throw new Error(`Host [${host}] is not labelled type=cpanel; per-branch preview scoping only applies to cPanel hosts.`);
    }

    if (!hostConfig.deploy_path) {
        throw new Error(`Host [${host}] has no deploy_path configured in ${deployFile}.`);
    }

    const derived = await runBridge(host, hostConfig.deploy_path, branch);

    return {
        host,
        branch,
        ...derived,
        databaseNamingNote: hostConfig.labels?.db === 'mysql'
            ? `Database name will be "<remote_user>_<name label, lowercased>_<env label, lowercased>_${derived.scope}" (capped at 64 chars; deploy fails clearly instead of silently truncating if it would exceed that).`
            : 'This host is not labelled db=mysql; no database will be created.',
    };
}
