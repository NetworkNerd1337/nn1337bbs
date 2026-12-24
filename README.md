# NN1337 BBS

A web-reachable bulletin board system in the spirit of **TriBBS** and the other DOS boards of the early
1990s: hot-key menus, message conferences, private mail, file areas, bulletins, news, a userlog, one-liners,
a sysop menu - and **doors**. Everything is 80x25 text in the 16-colour VGA palette.

Live at <https://nn1337bbs.ryanthomashuff.com> (`nn1337.networknerd1337.com` forwards there).

The one deliberately modern feature is logon security: every account needs a password **and** a TOTP
authenticator app (QR enrolment during registration, ten one-time backup codes).

## Connecting

| How | What you need |
| --- | --- |
| Browser | Open the site. The page is an ANSI terminal emulator with a CP437 VGA font. |
| Real terminal | `curl -O https://nn1337bbs.ryanthomashuff.com/nn1337.py && python3 nn1337.py` (Python 3.8+, no packages) |

The board runs on shared web hosting, so only HTTPS/443 is reachable - there is no telnet or SSH listener.
`nn1337.py` speaks the same HTTPS protocol as the web page and draws into your own terminal emulator.

## Doors

A door is a `.zip` of Markdown files run by a sandboxed interpreter ("DoorScript"): no compiled code, no
access to the server. The sysop installs global doors; every caller can upload up to five of their own.
A caller's door is private until they share it from the door menu (`S`), after which every caller can play
it; the sysop can switch off or delete any door in the Door Manager.
The full language reference is [`doors/example/door.md`](doors/example/door.md). Callers can read it inside
the BBS (`R` on the door menu) or download the example door it belongs to (`E`).

Bundled global doors:

* **Legend of the Crimson Packet** (`doors/locp`) - a daily-turn fantasy RPG: forest fights, shops, bank,
  inn, masters, player-vs-player, and a red dragon made of packet fragments.
* **Crimson Packet Wars** (`doors/cpw`) - a daily-turn trading and combat game for many players: 99 nodes,
  exchanges with shared stock and prices, rigs, daemons, blockades, raids on other pilots and a siege of the Hive.
* **Port Scanner Pete** (`doors/example`) - a small guessing game written to be read.

## Requirements

* PHP 8.1+ with `pdo_mysql` (or `pdo_sqlite` for development), `openssl`, `mbstring`, `zip`
* MySQL / MariaDB in production; SQLite for local development and tests
* Apache or LiteSpeed honouring `.htaccess` (the repository root is the web root)

No Composer packages, no build step.

## Local development (Ubuntu / Debian)

```bash
sudo apt update && sudo apt install -y php-cli php-sqlite3 php-mysql php-mbstring php-zip python3
cp config.sample.php config.php
# edit config.php: use the sqlite 'db' line, set 'secure_cookie' => false, and set app_key to the output of:
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
php -S 127.0.0.1:8000 -t .
```

Open <http://127.0.0.1:8000/> (or `python3 nn1337.py http://127.0.0.1:8000/`). The first request creates
the schema, seed content and the sysop account; its one-time password is written to
`storage/INITIAL-SYSOP-PASSWORD.txt`. At first logon the sysop must enrol an authenticator and pick a new
password.

```bash
php tests/run.php            # all tests (SQLite, in memory)
php tests/run.php door       # one test file (tests/test_door.php)
php bin/door-lint.php doors/locp     # validate a door exactly as the BBS would
php bin/make-locp-art.php    # regenerate the game's art after editing the generator
```

## Deployment

The live site's `public_html` is a Git clone of this repository (hPanel: Websites, Manage, Advanced, Git).
Publishing a change is a `git pull` of the deployed branch on the server, started in one of three ways:

* hPanel, Git, "Deploy" next to the repository (or the Hostinger API operation "Deploy website Git repository")
* the auto-deployment webhook hPanel shows for the repository, added to GitHub under Settings, Webhooks,
  so that every push deploys by itself
* Hostinger's GitHub integration, once the Hostinger GitHub app has been given access to this repository

There is nothing to run on the server afterwards: the first request after a deploy notices the new
code, migrates the schema and reinstalls the bundled doors. `.htaccess` keeps `.git/` and all source
directories unreachable from the web.

Two things live **outside** the repository, in the hosting account's home directory (above every web root):

* `nn1337bbs.config.php` - database credentials and the key that encrypts TOTP secrets (see `config.sample.php`)
* `nn1337bbs-storage/` - uploads, installed doors, error log

## Licences

Code: AGPL-3.0 (see `LICENSE`). Font: "PxPlus IBM VGA 8x16" by VileR, CC BY-SA 4.0 (see `assets/FONT-LICENSE.txt`).
