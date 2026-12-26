# Contributing

:+1::tada: First off, yes, you can contribute and thanks already for taking the time if you do! :tada::+1:

## How we organize code

To keep track of different states of our code (current release, bug fixes, features) we use branches:

| Branch          | Used for                                                                 | PRs allowed?                |
| --------------- | ------------------------------------------------------------------------ | --------------------------- |
| `main`          | Latest released version                                                  | ❌                           |
| `develop-patch` | Working branch for next patch release, e.g. `5.0.x`                      | ✅                          |
| `develop-minor` | Working branch for next minor release, e.g. `5.x.0`                      | ✅                          |
| `v6/develop`    | Working branch for next major release, e.g. `6.0.0`                      | ✅                          |
| `fix/*`         | Temporary branches for single bugfix                                     | -                           |
| `feature/*`     | Temporary branches for single feature                                    | -                           |
| `release/*`     | Pre-releases in testing before they are merged into `main` when released | only during release testing |

We will review all pull requests (PRs) to `develop-patch`, `develop-minor` and `v6/develop` and merge them if accepted, once an appropriate version is upcoming. Please understand that this might not be the immediate next release and might take some time.

## How you can contribute

### Report a bug

When you find a bug, the first step to fixing it is to help us understand and reproduce the bug as best as possible. When you create a bug report, please include as many details as possible. Fill out [the template](https://github.com/getkirby/kirby/issues/new?template=bug_report.md) because the requested information helps us resolve issues so much faster.

### Bug fixes

For bug fixes, please create a new branch following the name scheme: `fix/issue_number-bug-x`, e.g. `fix/234-this-nasty-bug`. Limit bug fix PRs to a single bug. **Do not mix multiple bug fixes in a single PR.** This will make it easier for us to review the fix and merge it.

- Always send bug fix PRs against the `develop-patch` branch––not `main`.
- Add a helpful description of what the PR does if it is not 100% self-explanatory.
- Every bug fix should include a [unit test](#tests) to avoid future regressions. Let us know if you need help with that.
- Make sure your code [style](#style) matches ours and includes [comments/in-code documentation](#documentation).
- Make sure your branch is up to date with the latest state on the `develop-patch` branch. [Rebase](https://help.github.com/articles/about-pull-request-merges/) changes before you send the PR.
- Please *don't* commit updated dist files in the `panel/dist` folder to avoid merge conflicts. We only build the dist files on release. Your branch should only contain changes to the source files.

### Features

For features create a new branch following the name scheme: `feature/issue_number-feature-x`, e.g. `feature/123-awesome-function`. Our [feedback platform](https://feedback.getkirby.com) can be a good source of highly requested features. Maybe your feature idea already exists and you can get valuable feedback from other Kirby users. Focus on a single feature per PR. Don't mix features!

- Always send feature PRs against the `develop-minor` branch––not `main`.
- Add a helpful description of what the PR does.
- New features should include [unit tests](#tests). Let us know if you need help with that.
- Make sure your code [style](#style) matches ours and includes [comments/in-code documentation](#documentation).
- Make sure your branch is up to date with the latest state on the `develop-minor` branch. [Rebase](https://help.github.com/articles/about-pull-request-merges/) changes before you send the PR.
- Please *don't* commit updated dist files in the `panel/dist` folder to avoid merge conflicts. We only build the dist files on release. Your branch should only contain changes to the source files.

We try to bundle features in our major releases, e.g. `6.0`. That is why we might only review and, if accepted, merge your PR once an appropriate release is upcoming. Please understand that we cannot merge all feature ideas or that it might take a while. Check out the [roadmap](https://roadmap.getkirby.com) to see upcoming releases.

### Translations

We are really happy about any help with translations. Please do not directly translate JSON files, though. We use a service called Transifex to handle [all translations](https://translation.getkirby.com/). Create an account there and send us a request to join our translator group. Additionally, also send an email to <support@getkirby.com>. Unfortunately, we don't get notified properly about new translator requests.

### AI tools

You may use AI tools, but you need to understand, test and submit the change yourself and answer review questions personally. We close PRs that were submitted by autonomous agents.

## How we write code

### Development setup

We recommend the [Kirby sandbox](https://github.com/getkirby/sandbox) as your local development environment. Set up a `sandbox.test` virtual host pointing to its `/public` folder (e.g. with [Laravel Herd](https://herd.laravel.com)):

```bash
# Clone and initialize
git clone git@github.com:getkirby/sandbox.git
cd sandbox
git submodule update --init --recursive

# Create a sandbox.test virtual host (requires Laravel Herd)
herd link
```

The sandbox comes with a pre-configured admin account (`test@getkirby.com` / `12345678`).

#### Backend (PHP)

We use [`cpx`](https://github.com/laravel/cpx) to run our PHP dev tools (e.g. PHP CS Fixer, PHPUnit, Psalm). Instead of installing each tool globally, `cpx` pulls and runs the right version on demand. The versions are pinned per branch in `composer.json`, so checking out a different branch automatically uses the matching tool versions.

Install `cpx` globally once via Composer:

```bash
composer global require cpx/cpx
```

Make sure Composer's global `bin` directory is on your `PATH` (run `composer global config bin-dir --absolute` to find it). After that you don't need to install PHPUnit, Psalm or PHP CS Fixer globally. The `composer` scripts (`composer fix`, `composer test`, `composer analyze`) call them through `cpx` for you.

#### Frontend/Panel (JavaScript, Vue)

Start the Panel dev server from the `kirby/panel` folder:

```bash
cd kirby/panel
npm install
npm run dev
```

### Style

We use an [`.editorconfig`](https://editorconfig.org) file to enforce basic formatting rules (UTF-8, LF line endings, tab indentation) across editors. Most editors support this natively or via a plugin.

#### Backend (PHP)

We use [getkirby/php-cs](https://github.com/getkirby/php-cs) to ensure a consistent style for our PHP code. Run `composer fix` in the `kirby` folder to check for inconsistencies and fix them (this runs it through [`cpx`](#development-setup), no separate installation needed). Our automated PR checks will fail if there are code style issues with your code.

#### Frontend/Panel (JavaScript, TypeScript, Vue)

We use [Oxfmt](https://oxc.rs/docs/guide/usage/formatter) to ensure a consistent style for our JavaScript, TypeScript and Vue code. After running `npm install` in the `kirby/panel` folder, you can run `npm run format` to check for inconsistencies and `npm run format:fix` to fix them. We also use [ESLint](https://eslint.org) which you can use by running `npm run lint` and/or `npm run lint:fix`.

### Documentation

In-code documentation and comments help us understand each other's code — or our own code after some months. Especially when matters get more complicated, we try to add a lot of comments to explain what the code does or why we implemented it like this. Even better than good comments is good code that is easy to understand.

#### Backend (PHP)

We use PHP [DocBlocks](https://docs.phpdoc.org/guide/references/phpdoc/basic-syntax.html#what-is-a-docblock) for classes and methods.

#### Frontend/Panel (JavaScript, Vue)

We use [JSDoc](https://jsdoc.app) for documenting JavaScript code, especially for [Vue components](https://vue-styleguidist.github.io/docs/Documenting.html).

#### Public documentation

We also document Kirby on the Kirby website at <https://getkirby.com>. However we recommend to wait with writing public documentation until the feature PR is merged. If you don't know where the documentation for a feature best belongs, don't worry. We can take care of writing the docs.

### Tests

Unit and integration tests help us prevent regressions when we make changes to the code. Every bug fix should also add a unit test for the fixed bug to make sure we won't re-introduce the same problem later down the road. Every new feature should be accompanied by unit tests to protect it from breaking through future changes.

Our PR checks use the shared workflows from [getkirby/actions](https://github.com/getkirby/actions), which run the same composer and npm scripts as you do locally. To run all of them before you open a PR, use `composer ci` in the `kirby` folder and `npm run ci` in `kirby/panel`.

#### Backend (PHP)

We use [PHPUnit](https://phpunit.de) for unit tests for our PHP code. You can find all existing tests in the [`kirby/tests` subfolders](https://github.com/getkirby/kirby/tree/main/tests). Take a look to see how we usually structure our tests. Run the full test suite from the `kirby` folder with:

```bash
composer test
```

We use [Psalm](https://psalm.dev) for static type analysis. You can run it from the `kirby` folder with:

```bash
composer analyze
```

Both `composer test` and `composer analyze` run their tools through [`cpx`](#development-setup), so make sure it's installed first.

Our automated PR checks will fail if PHPUnit or Psalm report issues with your code.

#### Frontend/Panel (JavaScript, Vue)

The Panel doesn't have extensive test coverage yet. That's an area we are still trying to improve.

We use [vitest](https://vitest.dev) for unit tests for JavaScript. Tests are placed in a `*.test.js` file next to the actual JavaScript file. Run them from the `kirby/panel` folder with:

```bash
npm run test
```

### Commit messages

We broadly follow the [Conventional Commits](https://www.conventionalcommits.org) specification:

#### Commit subject

```
<type>: <Description>
<type>!: <Description>
```

`!` signifies that the commit includes breaking changes (this is **required** if there are breaking changes in the commit; also add an explanation in the footer in this case, see below).

#### Types

| Type | Used for | Include in |
| --- | --- | --- |
| `feat` | implements a new feature/enhancement | minor |
| `fix` | fixes a bug or regression | minor/patch |
| `refact` | refactors existing code | minor |
| `chore` | not tied to any specific feature, e.g. bumping version, modifying `.gitignore` | minor |
| `build` | changes to the CI | minor |
| `docs` | adds, updates, or revises (in-code) documentation | minor/patch |
| `style` | updates or reformats the style of the source code | minor/patch |
| `perf` | improves the performance | minor |
| `test` | adds missing tests or corrects/improves existing tests (without changes to core code) | minor/patch |
| `i18n` | fixes or improves the localization files (without changes to core code) | minor/patch |
| `deprecate` | deprecates existing functionality | minor |

Any commit containing a breaking change has to be included in a major release, no matter which type it belongs to.

#### Description

The description contains a concise description of the change.

- Use the imperative, present tense: "change" not "changed" nor "changes" — think of `This commit will…` or `This commit should…`
- Capitalize the first letter
- No dot (`.`) at the end

#### Commit body

```
<body>

BREAKING CHANGE: explanation
Fixes #123
Resolves #123
Co-Authored-By: Name <them@email.com>
```

The body should include the motivation for the change and contrast this with previous behavior.

- Is **optional**
- Use the imperative, present tense: "change" not "changed" nor "changes"

Optionally, footers can be added to the body after a blank line:

- **Breaking changes** must be explained. They start with `BREAKING CHANGE:` followed by a space.
- `Fixes`/`Resolves` followed by an issue number from the same repository
- `Co-Authored-By` when squashing has hidden another author

## And last…

Let us know [in the forum](https://forum.getkirby.com) if you have questions.

**And once more: thank you!** :+1::tada:
