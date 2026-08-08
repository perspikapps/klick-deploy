const SEMVER_TAG = /^v\d+\.\d+\.\d+(-.+)?$/;

/**
 * Resolves which environment a given branch/tag/event would deploy to,
 * mirroring the exact conditional order implemented in
 * `actions/run-deployer/action.yml` and `actions/list-hosts/action.yml`.
 *
 * Keeping this logic in one place (and documented step-by-step) lets an
 * agent answer "what would deploying branch X actually do?" without having
 * to read and mentally execute the shell conditionals in those two files.
 *
 * @param {object} params
 * @param {string} params.ref Branch or tag name (e.g. "main", "release/2.0", "v1.2.3", "v1.2.3-rc.1", "feature/foo").
 * @param {'push'|'pull_request_ready_for_review'|'workflow_dispatch'} [params.eventType]
 */
export function resolveEnvironment({ ref, eventType = 'push' }) {
    if (!ref || typeof ref !== 'string') {
        throw new Error('`ref` is required (a branch or tag name).');
    }

    if (eventType === 'pull_request_ready_for_review') {
        return {
            environment: 'unstable',
            reason: 'A pull request marked ready for review, or a new commit pushed to an already-ready PR, always deploys the exact commit to the unstable environment as an isolated per-branch preview.',
            deployerCheckout: '<the exact commit SHA, not a branch name>',
            isPreview: true,
        };
    }

    if (ref.startsWith('release/')) {
        return {
            environment: 'staging',
            reason: 'Branches under release/* deploy to staging.',
            deployerCheckout: ref,
            isPreview: false,
        };
    }

    if (ref === 'main') {
        return {
            environment: 'production',
            reason: 'The main branch deploys to production.',
            deployerCheckout: ref,
            isPreview: false,
        };
    }

    if (SEMVER_TAG.test(ref)) {
        const isPrerelease = ref.includes('-');

        return {
            environment: isPrerelease ? 'staging' : 'production',
            reason: isPrerelease
                ? 'A pre-release tag (contains "-", e.g. v1.2.3-rc.1) deploys to staging.'
                : 'A stable release tag (vX.Y.Z, no "-" suffix) deploys to production.',
            deployerCheckout: ref,
            isPreview: false,
        };
    }

    if (eventType === 'workflow_dispatch') {
        return {
            environment: null,
            reason: 'workflow_dispatch runs against an arbitrary branch have no automatic environment mapping; the caller must supply `environment` explicitly (e.g. "unstable" for a preview).',
            deployerCheckout: ref,
            isPreview: null,
        };
    }

    return {
        environment: null,
        reason: 'This ref does not match any automatic environment rule (not main, not release/*, not a vX.Y.Z tag, and not a PR ready for review). Pushing it will not trigger a deploy under the current Deploy workflow triggers.',
        deployerCheckout: null,
        isPreview: false,
    };
}
