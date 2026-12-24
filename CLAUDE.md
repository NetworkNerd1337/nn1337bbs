# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

NN1337 BBS: a TriBBS-styled bulletin board served over HTTPS. Plain PHP 8 (no Composer, no build step),
MySQL in production, SQLite for tests and local dev. The repository root is the web root.

## Commands

```bash
php tests/run.php                  # whole suite, in-memory SQLite
php tests/run.php locp             # one file: tests/test_<name>.php  (auth, bbs, cpw, door, hardening, locp)
NN_VERBOSE=1 php tests/run.php     # list every passing check too
NN_TEST_DSN='mysql:host=127.0.0.1;dbname=nn_test;charset=utf8mb4' NN_TEST_USER=u NN_TEST_PASS=p php tests/run.php   # same suite on MySQL (drops all tables in that DB)
php bin/door-lint.php doors/locp   # compile/validate a door directory; this is exactly the upload validator
php bin/make-locp-art.php          # regenerate doors/locp/art/* (all of that directory is generated)
php bin/make-cpw-art.php; php bin/make-cpw-data.php   # same for doors/cpw/art/* and doors/cpw/data/net.md
php -S 127.0.0.1:8000 -t .         # dev server; needs ./config.php (see README)
python3 nn1337.py http://127.0.0.1:8000/   # terminal client against the dev server
find . -name '*.php' -not -path './storage/*' -print0 | xargs -0 -n1 php -l   # syntax check (CI does this)
```

There is no linter or formatter configured. CI (`.github/workflows/ci.yml`) runs the syntax check, door
lint and the test suite on SQLite and again on MariaDB. MySQL strict mode raises errors SQLite does not
(a value longer than its column, a multi-byte string cut mid-character), so bound every string by
characters (`mb_substr`) before it reaches an insert. The checkout step is plain `git` because the
repository uses SHA-256 object names, which `actions/checkout` cannot clone.

## Architecture

### One request = one turn
`api.php` is the only endpoint. The client POSTs `{input}`; `NN\App::handle()` runs and returns
`{out, prompt, download, bye}` where `out` is ANSI text and `prompt.mode` (`key`, `line`, `pass`, `pause`,
`upload`) tells the client what to collect next. There is no long-lived process and no socket: a caller's
entire position lives in the `sessions.state` JSON (`$app->S`).

Screens are classes in `app/Screens/`, steps are their `s_<name>(?string $in)` methods. `$S['mod']` /
`$S['step']` name the method that receives the *next* input. A step must end in exactly one of:
`$a->ask(step, mode)` (stop and wait), `$a->go(Mod, step)` (chain immediately), `$a->call()/ret()`
(subroutine via `$S['stack']`, used by `Editor`), or `$a->pager()/pause()`. Per-screen scratch data is
`$S['d']`; `go()` with a third argument replaces it. Because every step is re-entered from a fresh PHP
process, anything needed later must be put in `$S`, never in object properties.

`App::handle()` also owns three cross-cutting rules, so screens need not repeat them: a logged-on caller's
turns are serialised with a per-user file lock (overlapping requests would otherwise overwrite each other's
state), a caller with `must_change_pass` set is routed to `Login::s_forced` whatever their saved position,
and sessions that have not logged on are capped per address (`MAX_ANON_PER_IP`). It also keeps the caller's
clock: `call_minutes` is a daily allowance (UTC day, `users.time_day`/`time_used`), not a per-call one, and the
sysop is exempt. "Address" everywhere means `App::netKey()`: an IPv4 address or an IPv6 /64. On the live host
`REMOTE_ADDR` is the caller's own address (checked against the sessions table), so no forwarded header is read.
`App::allow()` is the per-caller limit for things that write (messages, one-liners); it reuses `login_attempts`
(`w:` keys), whose rows are purged after an hour.

Input conventions the clients rely on: for `line`/`pass` the *client* echoes and adds the newline; for
`key` the *server* echoes the key. `hello: true` (page load) resets a session to a safe screen.

### Output is pipe codes
Screens write `|NN` pipe codes (`|00`-`|15` fg in CGA order, `|16`-`|23` bg, `|CL`); `NN\Ansi::pipe()`
turns them into SGR. All untrusted text (handles, messages, door input) must go through `Ansi::esc()` /
`Screen::e()` first - it strips control characters and neutralises pipe codes. Output is UTF-8; CP437
glyphs are written as their Unicode equivalents. Two private APC sequences are understood by both clients
and ignored by real terminals: `ESC _ D<ms> ESC \` (pause, used for animation) and `ESC _ F<name> ESC \`
(web-only screen effect).

### Clients
`index.html` + `assets/term.js` is a hand-written ANSI terminal (80 columns, scrollback, VGA webfont) and
`nn1337.py` is the stdlib-only terminal client. Both implement the same protocol; change one, change the
other. Browsers hold the session token only in an HttpOnly SameSite=Strict cookie; the CLI gets it in the
JSON body and sends `X-NN-Session`. Every POST must carry an `X-NN-Client` header (CSRF guard). The CSP in
`.htaccess` forbids inline script/style, so `term.js` only sets classes and CSSOM properties. Assets are
cached for a week, so bump the `?v=` on `term.js`/`term.css` in `index.html` whenever either changes.

### Auth
`Screens/Login.php` owns logon, registration, mandatory TOTP enrolment and the forced password change.
A user row is only created after the enrolment code verifies. TOTP secrets are AES-256-GCM sealed with
`config.app_key` (`Crypto`), backup codes are stored as keyed HMACs, used TOTP steps are remembered
(`totp_last_step`) so a code cannot be replayed, the session token is rotated at logon (which also ends the
caller's other sessions, as do password and authenticator changes). Failures are counted in `login_attempts`
under several keys (`Login::LIMITS`): wrong passwords per handle+address, so a stranger cannot lock someone
out; wrong second factors per handle; plus address-wide and handle-wide backstops. The same table rate-limits
registrations (`r:`) and re-authentication in Settings (`s:`). `Totp` and `Qr` are in-house (no dependencies);
`tests/test_auth.php` pins their behaviour.

### Door engine (`app/Door/`)
Doors are data, not code. `Compiler` reads a door directory (`door.md` manifest, `scenes/*.md`,
`data/*.md` tables, `art/*`) and emits a flat instruction list per scene with resolved jumps; **compiling
is the validator** - unknown directives/functions, bad jumps, non-whitelisted files, escape sequences and
size limits are all compile errors and nothing is installed. `Expr` is the expression parser/evaluator
(AST of plain arrays, so it survives `json_encode`). `Package` handles zip uploads (two-pass, never
`extractTo`) and copies the door plus `compiled.json` into storage. `Runtime` executes one turn: it
resumes at `scene + pc` from `$S['door']`, runs until a `@pause/@key/@input/@menu`, and enforces step,
wall-clock, output, delay, saved-state and news budgets (the constants at the top of `Runtime`). Player variables are one JSON row per (door, user) in `door_state`; `user_id 0`
holds the door's globals. The language reference for door authors is `doors/example/door.md` - update it
whenever a directive or function changes (`Expr::FUNCS` is the function whitelist).

A door row has an owner (`owner_id`, 0 = global) and two switches: `shared` is the owner's (a caller's door
is private until they share it from the door menu) and `enabled` is the sysop's. `Screens\Doors::canRun()` is
the single access rule; launching another caller's door first shows who wrote it, because a door owns the
screen and could imitate a BBS prompt. The door menu's `R` pages `doors/example/door.md` itself.

`doors/*/` in the repo are the bundled **global** doors. `doors/locp` (Legend of the Crimson Packet) is a
full game written only in DoorScript; its monster/master tables in `data/foes.md` are balanced against
the level-up formulas in `scenes/people.md` (`won_master`) - change them together.
`doors/cpw` (Crimson Packet Wars) is a multi-player trading game. Its map and autopilot table
(`data/net.md`) and all of its art are generated (`bin/make-cpw-data.php`, `bin/make-cpw-art.php`); the map is
fixed by a seed, and regenerating it with a different one strands existing pilots' positions and stock.
DoorScript has no arrays, so the shared economy lives in two packed strings (`g.stk`, `g.dep`), read and written
one fixed-width field at a time by the `stk_*`/`dep_*` scenes. Strings are capped at 2,000 characters when
stored, which is what bounds the map at 99 nodes.

### Database
`Schema::TABLES` is one portable DDL (placeholders `{PK}`, `{TEXT}`) for both drivers; `migrate()` is
idempotent `CREATE TABLE IF NOT EXISTS`, so adding a column to an existing table needs an explicit
`ALTER` there. Timestamps are unix ints (UTC). Write SQL that runs on both MySQL and SQLite: no
`ON DUPLICATE KEY`/`ON CONFLICT`, no `FOR UPDATE`; bind `LIMIT` values as ints.

### Deploy and self-upgrade
The live `public_html` is a Git clone of this repo; a deploy is a `git pull` there (see README). `Setup::ensure()` runs on every
request and compares `Setup::version()` (the `VERSION` file plus mtimes of `doors/`, `Schema.php`,
`Compiler.php`) with `storage/.installed`; on a mismatch it migrates, seeds, and reinstalls bundled doors.
So schema or door changes need no server-side step - but they must be safe to run against live data.
Config (`~/nn1337bbs.config.php`, found by walking up from the web root) and storage
(`~/nn1337bbs-storage/`) live in the hosting account's home, never in Git; `.htaccess` additionally denies `app/`, `bin/`, `doors/`, `tests/` and every `.php` except
`api.php`. When adding a new web-reachable file type or path, check those rewrite rules.

Security level 255 is sysop (`App::SYSOP`); new callers get 10; conferences, file areas and the sysop
screens gate on it.
