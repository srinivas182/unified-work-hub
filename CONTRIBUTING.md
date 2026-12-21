# Contributing

## Workflow

1. Pick a story from the current sprint.
2. Create a branch from `main`: `feature/<short-name>`, `fix/<short-name>`, `chore/<short-name>` or `docs/<short-name>`.
3. Commit using [Conventional Commits](https://www.conventionalcommits.org/): `feat(workflow): add condition step`.
4. Open a pull request using the template. Keep PRs small and focused.
5. CI must pass (tests, static analysis, security scans). One approving review is required; two for changes to authentication, tenancy, payments, payroll or infrastructure.
6. Squash-merge into `main`. `main` is always releasable.

## Pull request checklist

- [ ] Linked to a sprint story
- [ ] Meets the [definition of done](docs/delivery/definition-of-done.md)
- [ ] Tenant isolation tests for new tenant models/endpoints
- [ ] OpenAPI spec and API client updated (if the API changed)
- [ ] Migrations backward-compatible
- [ ] Screenshots or recording for UI changes
- [ ] ADR added or updated for architectural changes

## Architecture changes

Propose them as a new ADR in `docs/adr` (copy the latest, increment the number) in the same pull request or before it.

## Reporting security issues

Do not open public issues for vulnerabilities. Contact the security lead directly. A formal disclosure policy and bug bounty follow in Sprint 46.
