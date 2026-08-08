<?php

namespace {
    require_once __DIR__.'/../../src/tasks/helpers.php';

    it('derives a deterministic, bounded slug from a branch name', function () {
        $first = \Deployer\branchScopeSlug('feature/foo-bar');
        $second = \Deployer\branchScopeSlug('feature/foo-bar');

        expect($first)->toBe($second);
        expect($first)->toMatch('/^[a-z0-9-]+$/');
        expect(strlen($first))->toBeLessThanOrEqual(17); // 10 char label + '-' + 6 char hash
    });

    it('produces different slugs for different branches that truncate to the same label', function () {
        $a = \Deployer\branchScopeSlug('feature-foo-one');
        $b = \Deployer\branchScopeSlug('feature-foo-two');

        expect($a)->not->toBe($b);
    });

    it('sanitizes non alphanumeric characters', function () {
        expect(\Deployer\branchScopeSlug('PR-123'))->toStartWith('pr-123-');
        expect(\Deployer\branchScopeSlug('fix/JIRA_42!!'))->toStartWith('fix-jira-4');
    });

    it('throws when the branch name has no alphanumeric characters', function () {
        expect(fn () => \Deployer\branchScopeSlug('___'))
            ->toThrow(\RuntimeException::class, 'Cannot derive a preview scope');
    });

    it('respects a custom max label length', function () {
        $slug = \Deployer\branchScopeSlug('feature-a-very-long-branch-name', 4);

        expect($slug)->toStartWith('feat-');
    });

    it('rejects a non-positive max label length', function () {
        expect(fn () => \Deployer\branchScopeSlug('feature/foo', 0))
            ->toThrow(\RuntimeException::class, 'maxLabelLength must be at least 1');

        expect(fn () => \Deployer\branchScopeSlug('feature/foo', -1))
            ->toThrow(\RuntimeException::class, 'maxLabelLength must be at least 1');
    });
}
