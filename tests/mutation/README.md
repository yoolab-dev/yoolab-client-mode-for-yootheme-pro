# Mutation testing

The unit tests and the code have one author, so a green suite says little by itself. This check asks the other
question: **when the code is wrong, does a test fail?**

Pest changes one detail of the code at a time (a *mutant*: `>` becomes `>=`, a call is removed, a `return` comes too
early) and runs the tests that execute that line. A mutant no test notices *survived*: the suite would let that wrong
answer through. The **score** is the share of mutants that were noticed. Code that no test runs counts against it.

## Run it

```bash
composer mutate                                                          # everything, about 35 seconds on 8 processors
tests/mutation/run.sh --path=modules/clientmode/src/Markup.php --min=0   # one class, while you write its tests
tests/mutation/run.sh --id=01612b013a4aa10d                              # one mutant again, by the id printed with it
```

It needs PHP with a coverage driver (pcov). Where PHP has none, the script starts itself again in a PHP 8.4 container
(`Dockerfile`, built on first use on top of the lab's WordPress image). The container gets a copy of the repo, no
network and no privileges: a mutant is this plugin with a fault put in. CI installs pcov itself (job *Mutation tests*)
and needs no container.

Mutated: `modules/clientmode/src` (the core: which routes a client may use, what counts as content, how a sent layout is
merged and its values are cleaned) and `modules/clientmode-wordpress/src/Updates.php` (the update notice). Left out: the
two adapters. Their unit tests run them against stand-ins for WordPress and Joomla, so a mutant that survives there says
as much about the stand-in as about the code; what they do on real sites is tested by `tests/e2e/`. A new path goes into
`paths` in `settings` **and** into `<source>` in `phpunit.xml`; without the second, every mutant in it counts as not
covered.

## The number

`min` in `settings` (beside `run.sh`) is the lowest score a run may have; below it the command fails. It only moves up:
raise it when the score has risen by a whole percent.

| Run | Mutants | Noticed | Survived | Not covered | Score |
|---|---|---|---|---|---|
| 2026-12-31, first | 961 | 658 | 116 | 187 | 68.47 % |
| 2026-12-31, with tests for the rebuilt layout, the merge, the page request, links and markup at their edges | 961 | 798 | 48 | 115 | 83.04 % |
| 2026-12-31, with whole results for the fields a client gets, the editor's data and files, and patterns PHP gives up on | 961 | 817 | 31 | 113 | 85.02 % |

"Noticed" includes one mutant that made a test run forever and was stopped.

## When the score falls

A change came in without a test that would notice it going wrong.

1. Read the list above the score: every survivor has its file and line, the change that was made, and an id.
2. For each one in the code you changed, write the test that fails with that change. Compare whole results (`toBe`):
   a `toContain` lets output through that is wrong beside the match.
3. A mutant that no input can tell from the code is *equivalent*. Add it to the groups below, with the reason.
4. Never lower `min` to get a push through. If the score fell because code was removed, say so in the commit.

## Survivors that stay

**Not covered, 113.** 111 are on lines PHP does not execute: constants and property defaults (the allowed tags of a
drawing, the names of content fields, the allowed schemes, the longest address). Pest reports a mutant there as not
covered whatever the tests do. Most take one name out of an allow-list, which makes the plugin refuse more, not less. Two
lists work the other way round, and tests go through them name by name: the elements that hold code
(`Content::CODE_TYPES`) and the attributes that take an address (`Markup::URL_ATTRIBUTES`). The other 2 are the first line of a `match (true)`, which the coverage driver does not count.

**Survived, 31.** Read one by one on 2026-12-31:

| Kind | Mutants |
|---|---|
| Another text where a missing value counts as an empty one: neither is a name, a type or a checksum the code knows | 10 |
| A cast to text of what PHP declares as "text, null or false" and is always text there: an input that would make it null is refused one step earlier, or does not exist | 11 |
| No input tells them apart: the value beside a key of which only the key is read, an answer read as an array or as an object, a number compared before or after it is made whole, a list with or without its doubles, a number for a key where PHP makes it a number again | 7 |
| It costs time only: the fields of an element type worked out again for each element | 1 |
| `(array)` around the tabs of a panel, which YOOtheme always sends as a list | 1 |
| `Updates.php:157`: an update list without its part `response`; the next `??` catches it | 1 |

## Traps

- **Never pass `--processes`.** Pest hands it to the run of every mutant, PHPUnit refuses the unknown option, and a run
  that fails counts as a mutant noticed: 100 % of the covered code, meaning nothing. `--parallel` alone uses the CPUs
  the process may use.
- **Every test file must run alone.** `--parallel` gives each file its own process; a class or function defined in
  another test file is not there, and the whole run ends after a second with exit code 2. Shared stand-ins live in
  `tests/doubles/`, and each test file requires the ones it uses.
- **The score depends on the machine.** Run the CI job under `act` before you trust a new `min`, and take the lower score.
- Ids change with the path of the repo and with every edit of the file: they are good for one sitting.
