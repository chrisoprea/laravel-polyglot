# Contributing

Thank you for considering a contribution.

## Pull requests

- Add tests for every change, and run `composer test` before you push.
- If you touch the contracts in `proto/` or `examples/contracts/`, run `scripts/contracts.sh` and commit the regenerated code.
- Keep `Polyglot\Bridge\Core` free of Laravel. `tests/Architecture` enforces it.

## Commit messages

Releases are cut automatically from the commit history, so commit messages follow [Conventional Commits](https://www.conventionalcommits.org):

```
fix(routing): keep tenants without a key on the primary
feat(shadow): compare repeated fields without order
feat!: drop Laravel 12
```

`fix` releases a patch, `feat` a minor version, and a `!` or a `BREAKING CHANGE:` footer a major version. `docs`, `test`, `ci`, `refactor` and `chore` release nothing.
