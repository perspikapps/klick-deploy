import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { load as loadYaml } from 'js-yaml';

/**
 * Loads and parses a klick-deploy `deploy.yml` file.
 *
 * @param {string} deployFile Path to the deploy.yml file (relative paths are
 *   resolved against the current working directory, matching how the
 *   `list-hosts` GitHub Action resolves `inputs.deploy-file`).
 * @returns {{ config: object, hosts: Record<string, object> }}
 */
export function loadDeployConfig(deployFile = 'deploy.yml') {
    const path = resolve(process.cwd(), deployFile);
    let raw;

    try {
        raw = readFileSync(path, 'utf8');
    } catch (error) {
        throw new Error(`Could not read deploy file [${path}]: ${error.message}`);
    }

    let parsed;

    try {
        parsed = loadYaml(raw);
    } catch (error) {
        throw new Error(`Could not parse deploy file [${path}] as YAML: ${error.message}`);
    }

    if (typeof parsed !== 'object' || parsed === null) {
        throw new Error(`Deploy file [${path}] did not parse to an object.`);
    }

    const hosts = parsed.hosts;

    if (typeof hosts !== 'object' || hosts === null) {
        throw new Error(`Deploy file [${path}] has no top-level "hosts:" map.`);
    }

    return { config: parsed, hosts, path };
}

/**
 * Parses a klick-deploy selector string (`key1=value1&key2=value2`, or
 * `all`) into a plain key/value map, mirroring `actions/list-hosts/selector.awk`.
 */
export function parseSelector(selector) {
    const trimmed = (selector ?? 'all').trim();

    if (trimmed === '' || trimmed === 'all') {
        return {};
    }

    if (trimmed.includes('|')) {
        throw new Error("selector operator '|' is not supported");
    }

    const criteria = {};

    for (const pair of trimmed.split('&')) {
        const [key, value] = pair.split('=');

        if (!key || key === 'all') {
            continue;
        }

        criteria[key] = value ?? '';
    }

    return criteria;
}

/**
 * True when every key/value pair in `criteria` matches a label on the host
 * (AND semantics across keys — same as selector.awk).
 */
export function hostMatchesSelector(labels, criteria) {
    for (const [key, value] of Object.entries(criteria)) {
        if (String(labels?.[key] ?? '') !== String(value)) {
            return false;
        }
    }

    return true;
}

/**
 * Lists hosts from a deploy.yml file matching a selector.
 *
 * @param {object} params
 * @param {string} [params.deployFile]
 * @param {string} [params.selector] e.g. "env=production&type=cpanel", or "all"
 * @param {string[]} [params.labels] label names to include in each result
 */
export function listHosts({ deployFile = 'deploy.yml', selector = 'all', labels = [] } = {}) {
    const { hosts } = loadDeployConfig(deployFile);
    const criteria = parseSelector(selector);

    const results = [];

    for (const [alias, hostConfig] of Object.entries(hosts)) {
        const hostLabels = hostConfig?.labels ?? {};

        if (!hostMatchesSelector(hostLabels, criteria)) {
            continue;
        }

        const entry = { host: alias };

        for (const label of labels) {
            if (hostLabels[label] !== undefined) {
                entry[label] = hostLabels[label];
            }
        }

        results.push(entry);
    }

    return results;
}

const REQUIRED_HOST_FIELDS = ['hostname', 'deploy_path', 'remote_user'];

/**
 * Validates every host entry in a deploy.yml file for common configuration
 * mistakes: missing required fields, secrets declared as something other
 * than a map/list, and aliases that are not usable as a cPanel subdomain
 * when `labels.type == cpanel`.
 *
 * @param {object} params
 * @param {string} [params.deployFile]
 * @returns {{ valid: boolean, hosts: number, errors: Array<{host: string, message: string}>, warnings: Array<{host: string, message: string}> }}
 */
export function validateDeployConfig({ deployFile = 'deploy.yml' } = {}) {
    const { hosts } = loadDeployConfig(deployFile);
    const errors = [];
    const warnings = [];

    for (const [alias, hostConfig] of Object.entries(hosts)) {
        if (typeof hostConfig !== 'object' || hostConfig === null) {
            errors.push({ host: alias, message: 'Host entry is not a map.' });
            continue;
        }

        for (const field of REQUIRED_HOST_FIELDS) {
            if (hostConfig[field] === undefined || hostConfig[field] === '') {
                errors.push({ host: alias, message: `Missing required field "${field}".` });
            }
        }

        const labels = hostConfig.labels ?? {};

        if (labels.type === 'cpanel') {
            const parts = alias.split('.');

            if (parts.length < 2) {
                errors.push({
                    host: alias,
                    message: 'cPanel hosts must be configured as a subdomain (e.g. app-alpha.example.com) so per-branch preview scoping can derive a sibling subdomain.',
                });
            }
        }

        if (hostConfig.secrets !== undefined && (typeof hostConfig.secrets !== 'object' || hostConfig.secrets === null)) {
            errors.push({ host: alias, message: 'The "secrets" key must be a map or a list of environment variable names.' });
        }

        if (!labels.env) {
            warnings.push({ host: alias, message: 'No "env" label set; database naming and APP_DEBUG default to production-safe values.' });
        }
    }

    return {
        valid: errors.length === 0,
        hosts: Object.keys(hosts).length,
        errors,
        warnings,
    };
}
