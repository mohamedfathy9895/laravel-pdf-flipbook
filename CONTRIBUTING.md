# Helping

Thank you for looking at this. Small changes are welcome without asking. For larger ones,
open an issue first, so that nobody works for nothing.

## The easiest ways in

Each is one new file: [a language, a theme, a network for sharing, a way to compress, a
place for answers](docs/extending.md). There is also a list of
[tasks to begin with](docs/starter-issues.md), each with the place in the code.

A PDF that reads badly is a good report too. **Please do not attach a PDF that is not
yours to publish.** The font and the program that made it often say enough
(`pdffonts file.pdf`, `pdfinfo file.pdf`), or a page that you made with the same program.

## Set it up

You need Docker, and nothing else.

```
docker compose run --rm php composer install
sh docker/test.sh           # PHP, on four databases: two minutes
sh docker/test-viewer.sh    # the viewer, in three browsers: three minutes
sh docker/test-site.sh      # both together, on three real sites: four minutes
```

All of them take words to run only some tests, such as `sh docker/test.sh --filter Lead` or
`sh docker/test-viewer.sh reader`. `sh docker/build-demo.sh` makes a page to look at.

On Windows, run them inside WSL.

| Folder | |
|---|---|
| `src` | The Laravel package. `Http/Access.php` alone decides who may see what |
| `resources` | Its pages, scripts and styles. The scripts are plain modules, without a build |
| `packages/viewer` | The viewer, in TypeScript. After a change run `sh docker/build-viewer.sh` and commit `resources/dist` too |
| `tests`, `packages/viewer/test` | |
| `demo` | The sample magazines |

## What a change needs

- **A test that fails without it.** For something that readers or publishers use, also one
  in the browsers, which has axe look at the page.
- **For a new address:** `AccessTest` fails until it is in one of its lists. That is on
  purpose. Whatever gives out something of a page has to ask `Access::maySeePage()`.
- **Texts in every language.** If you do not speak one, say so in the pull request.
- **Nothing of others**: no real PDFs, names or pictures. Tests make their own PDFs.
- A line in [CHANGELOG.md](CHANGELOG.md), under "Unreleased", and the page in `docs` that
  it changes.

Write simply. Comments say why, not what. Code goes with the style around it.

By sending a change you agree that it is published under the [MIT licence](LICENSE).

Please also read the [code of conduct](CODE_OF_CONDUCT.md). For security problems, see
[SECURITY.md](SECURITY.md) and do not open an issue.
