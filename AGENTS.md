# Agent Instructions

Tasks are tracked in beads (`bd`): see [Beads Issue Tracker](#beads-issue-tracker) below, and the skill at `.agents/skills/beads/SKILL.md` for workflow guidance. Don't run `bd import` during normal operation: `.beads/issues.jsonl` is an export, not the source of truth.

## Non-Interactive Shell Commands

**ALWAYS use non-interactive flags** with file operations to avoid hanging on confirmation prompts.

Shell commands like `cp`, `mv`, and `rm` may be aliased to include `-i` (interactive) mode on some systems, causing the agent to hang indefinitely waiting for y/n input.

**Use these forms instead:**
```bash
# Force overwrite without prompting
cp -f source dest           # NOT: cp source dest
mv -f source dest           # NOT: mv source dest
rm -f file                  # NOT: rm file

# For recursive operations
rm -rf directory            # NOT: rm -r directory
cp -rf source dest          # NOT: cp -r source dest
```

**Other commands that may prompt:**
- `scp` - use `-o BatchMode=yes` for non-interactive
- `ssh` - use `-o BatchMode=yes` to fail instead of prompting
- `apt-get` - use `-y` flag
- `brew` - use `HOMEBREW_NO_AUTO_UPDATE=1` env var

<!-- BEGIN BEADS INTEGRATION v:1 profile:minimal hash:46cd31e7 -->
## Beads Issue Tracker

This project uses **bd (beads)** for issue tracking. Run `bd prime` to see full workflow context and commands.

### Quick Reference

```bash
bd ready              # Find available work
bd show <id>          # View issue details
bd update <id> --claim  # Claim work
bd close <id>         # Complete work
```

### Rules

- Use `bd` for ALL task tracking — do NOT use TodoWrite, TaskCreate, or markdown TODO lists
- Run `bd prime` for detailed command reference and session close protocol
- Use `bd remember` for persistent knowledge — do NOT use MEMORY.md files

**Architecture in one line:** issues live in a local Dolt DB; sync uses `refs/dolt/data` on your git remote; `.beads/issues.jsonl` is a passive export. See https://github.com/gastownhall/beads/blob/main/docs/core-concepts/sync-concepts.md for details and anti-patterns.

## Agent Context Profiles

The managed Beads block is task-tracking guidance, not permission to override repository, user, or orchestrator instructions.

- **Conservative (default)**: Use `bd` for task tracking. Do not run git commits, git pushes, or Dolt remote sync unless explicitly asked. At handoff, report changed files, validation, and suggested next commands.
- **Minimal**: Keep tool instruction files as pointers to `bd prime`; use the same conservative git policy unless active instructions say otherwise.
- **Team-maintainer**: Only when the repository explicitly opts in, agents may close beads, run quality gates, commit, and push as part of session close. A current "do not commit" or "do not push" instruction still wins.

## Session Completion

This protocol applies when ending a Beads implementation workflow. It is subordinate to explicit user, repository, and orchestrator instructions.

1. **File issues for remaining work** - Create beads for anything that needs follow-up
2. **Run quality gates** (if code changed) - Tests, linters, builds
3. **Update issue status** - Close finished work, update in-progress items
4. **Handle git/sync by active profile**:
   ```bash
   # Conservative/minimal/default: report status and proposed commands; wait for approval.
   git status

   # Team-maintainer opt-in only, unless current instructions forbid it:
   git pull --rebase
   bd dolt push
   git push
   git status
   ```
5. **Hand off** - Summarize changes, validation, issue status, and any blocked sync/commit/push step

**Critical rules:**
- Explicit user or orchestrator instructions override this Beads block.
- Do not commit or push without clear authority from the active profile or the current user request.
- If a required sync or push is blocked, stop and report the exact command and error.
<!-- END BEADS INTEGRATION -->

## Build & Test

PHP 8.3+, Composer, PHPUnit 11.5, 12 or 13. `README.md` is the user-facing guide and ships in the dist archive, so change it in the same PR as the code it describes. `composer.lock` is gitignored because this is a library, so CI and consumers resolve dependencies fresh.

```bash
composer install
composer ci          # everything CI runs: validate --strict, lint, analyse, test
composer test        # PHPUnit
composer lint        # php-cs-fixer check (PSR-12 + import order); `composer lint:fix` applies fixes
composer analyse     # PHPStan, level set in phpstan.dist.neon (8; no baseline)
vendor/bin/phpunit tests/Write/AddressTranslatorTest.php
vendor/bin/phpunit --filter testEveryWritableFieldIsCarriedOver
```

- `phpunit.xml.dist` sets `failOnWarning`, `failOnDeprecation` and `failOnNotice`, so a deprecation fails the run.
- Tests never touch the network: they use Symfony's `MockHttpClient`/`MockResponse` with fixtures shaped like real Bloomerang responses.
- `.php-cs-fixer.dist.php` deliberately avoids rules that rewrite docblock text; its header explains why.
- PHPStan: fix the type, don't suppress it. No baseline, no `@phpstan-ignore`.
- CI (`.github/workflows/ci.yml`) runs the quality job on PHP 8.3, and tests on PHP 8.3–8.6 with the highest dependencies plus PHP 8.3 with the lowest. A `runtime-dependencies` job installs with `--no-dev` and loads every class in `src/`, so a runtime dependency that is only in `require-dev` fails CI. Every action in every workflow (`ci.yml`, `claude.yml`, `claude-code-review.yml`) is pinned to a full commit SHA with a trailing `# vX.Y.Z` comment, and checkout steps set `persist-credentials: false`; Dependabot keeps the pins and the Composer dev tools updated. The one unpinned reference is the `plugin_marketplaces` git URL in `claude-code-review.yml`.

## What this is

A PHP client for the Bloomerang v2 REST API (`bangpound/bloomerang-api-client`, namespace `Bangpound\Bloomerang\Api\`, PSR-4 from `src/`).

**Scope:** a general client, but not full coverage. Add an endpoint or shape only when a consumer needs it. Workflows (for example acknowledgement sweeps or donation imports) belong in the consuming projects, not here. Known consumers are `../bloomerang-cli` and `../glue`. Do not propose edits to those repos; reading them to learn what they need is fine.

An earlier acknowledgement sweep built in this repo is kept, unmerged, on the local branch `archive/acknowledgement-sweep`.

## Structure

- `OpenApiHttpClient` decorates any Symfony `HttpClientInterface`. For a relative URL only, it supplies `base_uri`, `Accept` and `X-API-KEY`; an absolute URL, a scheme-relative one (`//host/...`, refused) or a caller-supplied `base_uri` never gets the key. It must sit inside `UriTemplateHttpClient`, because it does not expand `vars`. When given a `RequestValidator` it validates each request (method, URL, headers, and the `json` body) against the OpenAPI spec before sending. Consumers keep their own patched copy of the spec, because the published one is wrong in places. Response validation was removed on purpose; read the docblock before re-adding it.
- `Client` is the original thin wrapper: one method per endpoint, returning decoded arrays. Consumers already call it (`searchConstituents`, `getCustomFieldsByType`, `getTransactions`), so keep its signatures stable. Each call returns one page, and `getTransactions(accountIds: [])` means no filter; the readers are the paged, empty-list-safe equivalents.
- `Read/` holds one reader class per resource, for example `TransactionReader`.
- `Write/` holds the writers (`TransactionWriter`, `ConstituentWriter`, `AddressWriter`), which add no retry of their own and return a `WriteResult` instead of throwing on HTTP errors, plus `AddressTranslator` and `UntranslatableRecord`. A transaction translator stack once lived here; it was removed (see git history and the branch `archive/acknowledgement-sweep`).

## Conventions for new features

Follow the `Read`/`Write` pattern, not `Client`, for new work:

- **Readers** are `final readonly` classes that take `HttpClientInterface` in the constructor. Use URI-template `vars` for path parameters (`'transaction/{id}'`) and `query` for filters, and return decoded arrays. Paginated reads go through `Read\Paginator::all($path, $filters)`, which owns `skip`/`take` and the stop rule (empty page, or `TotalFiltered` read; never `Total`). Readers only build the filter query. List filters are pipe-delimited (`implode('|', $ids)`), as the spec declares them. An empty id list must short-circuit to no request, because an empty filter means no filter; where a filter is optional, `null` means not filtering and `[]` means none (see `TransactionReader::search()`). Reads are lazy generators, so HTTP errors surface inside the caller's `foreach`.
- **Writers** (`TransactionWriter`, `ConstituentWriter`, `AddressWriter`) are `final readonly` classes that send the body with the `json` option, so `OpenApiHttpClient` validates it, and return a `WriteResult`. They add no retry of their own and never throw on an HTTP status (`getContent(false)`); transport exceptions propagate, and so does `ValidationFailed` when the client validates. A retrying client underneath (Symfony's `RetryableHttpClient` retries POST on 423/425/429/502/503) can still duplicate a create, so consumers configure one that doesn't. When a writer's path has `vars`, wrap the test's `MockHttpClient` in `UriTemplateHttpClient`, as consumers' clients do, so the test asserts the expanded URL.
- **Translators** are `final readonly` classes with `translate(array $read): array`. They are closed allowlists: each read key is either carried over, explicitly read-only, or refused with `UntranslatableRecord`. Never silently drop a key you don't recognise.
- **Tests** go in `tests/` mirroring `src/`, using `MockHttpClient` and fixtures shaped like real responses (made-up data only). Assert the request that was sent as well as the result.
- **Evidence:** record API behavior that was measured against production in the docblock next to the code that depends on it, and in the commit message.

## API facts that are easy to get wrong

- **A transaction PUT replaces the set of designations, but merges each one sent with its `Id`** (measured 2026-12-14 on donations, recurring donations and payments, pledges and payments). A body without `Designations` keeps them all. A designation left out of `Designations` is deleted, and the amounts sent must add up to the transaction's `Amount` (otherwise 400, ErrorCode 1802). A designation sent with its `Id` keeps every field it omits (fund, type, custom values, `Id`, `DesignationNumber`, `RecurringDonationId`, `PledgeId`, `AcknowledgementInteractionIds`). One sent without `Id` is created new: new `Id` and `DesignationNumber`, `AcknowledgementStatus` reset to `No`, custom values lost. `AcknowledgementInteractionIds` can be set only alongside `AcknowledgementStatus: 'Yes'` in the same body (else ErrorCode 1803); `[]` clears it. `AcknowledgementStatus: null` (ErrorCode 302) and `AuditTrail` (ErrorCode 2) are refused; `CustomValues: []` is ignored. Soft credits were not measured.
- **Custom values are read in one shape and written in another.** The read shape is `{FieldId, FieldText, Value:{Id,Value}}`; the write shape depends on the field's `PickType`. Multi-pick values are read as a plural `Values` array per the spec (unmeasured). `GET customFields/{type}` returns a bare JSON array per the spec, not a `Results` envelope.
- **Paging:** `Total` ignores filters, so never stop on it. Use `TotalFiltered` where the endpoint provides it; otherwise stop on an empty page. A short page does not mean it's the last one.
- **Searching transactions by custom value** (`customFieldId` + `customFieldValue`) matches the whole value, never a substring, but compares loosely: a leading zero, a trailing `.0` or surrounding spaces still match (measured 2026-12-06, read-only). A value without its field id is HTTP 400.
- **An address PUT keeps omitted fields**: `PUT address/{id}` with only `Street` changed only `Street` (measured 2026-12-13). On create, State and Country are stored by name (`IL` → `Illinois`, `US` → `United States`), and a constituent's first address becomes primary even with `IsPrimary: false`.
- **`accountId`** is the constituent `Id`, not `AccountNumber`.
- **`AcknowledgementStatus`** has three values. `DoNotAcknowledge` is not the same as `No`, so never treat `!== 'Yes'` as "unacknowledged".
