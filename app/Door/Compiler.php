<?php
declare(strict_types=1);
namespace NN\Door;

use NN\Ansi;

/**
 * Validates a door directory and compiles it to a flat instruction list per scene.
 * Compiling IS the validator: anything it cannot fully understand is an error and the door is refused.
 *
 *   door.md          manifest (front matter) + free-form readme
 *   scenes/*.md      "# scene_name" headings, text lines and @directives
 *   data/*.md        "# table_name" followed by a Markdown table
 *   art/*.ans|.txt   static screens (pipe codes or real ANSI)   art/*.anim  frames split by "@frame [ms]"
 */
final class Compiler
{
    public const LIMITS = ['files' => 200, 'file_kb' => 128, 'total_kb' => 2048, 'scenes' => 600, 'ins' => 40000, 'rows' => 1000, 'frames' => 120];
    private const NAME = '/^[a-z][a-z0-9_]{0,31}$/';
    private const VAR = '/^((t|g)\.)?[a-z_][a-z0-9_]{0,31}$/';

    public array $errors = [];
    public array $warnings = [];
    private array $scenes = [];
    private array $refs = [];       // [scene target, where]
    private array $artRefs = [];
    private string $where = '';

    /** @return array|null compiled door, or null when $this->errors is non-empty */
    public function compile(string $dir): ?array
    {
        $dir = rtrim($dir, '/');
        $files = $this->scan($dir);
        if ($this->errors) return null;

        $manifest = $this->manifest($files['door.md'] ?? null);
        $tables = []; $art = []; $anims = [];
        foreach ($files as $rel => $path) {
            $this->where = $rel;
            $raw = (string)file_get_contents($path);
            if (str_starts_with($rel, 'scenes/')) $this->scenesFile($this->text($raw));
            elseif (str_starts_with($rel, 'data/')) $tables += $this->tablesFile($this->text($raw));
            elseif (str_starts_with($rel, 'art/')) {
                $name = pathinfo($rel, PATHINFO_FILENAME);
                if (!preg_match(self::NAME, $name)) { $this->err("art file names must be lower-case letters, digits and _"); continue; }
                $this->checkArt($raw);
                if (str_ends_with($rel, '.anim')) $anims[$name] = $rel; else $art[$name] = $rel;
            }
        }
        $this->where = 'door.md';
        $entry = $manifest['entry'] ?? 'start';
        if (!isset($this->scenes[$entry])) $this->err("entry scene '$entry' does not exist");
        foreach ($this->refs as [$t, $w]) if (!isset($this->scenes[$t])) $this->errors[] = "$w: unknown scene '$t'";
        foreach ($this->artRefs as [$kind, $t, $w]) if (!isset(($kind === 'anim' ? $anims : $art)[$t])) $this->errors[] = "$w: no art/$t." . ($kind === 'anim' ? 'anim' : 'ans') . ' in the package';
        if (count($this->scenes) > self::LIMITS['scenes']) $this->err('too many scenes');
        if (array_sum(array_map('count', $this->scenes)) > self::LIMITS['ins']) $this->err('door is too large (instruction limit)');
        if ($this->errors) return null;
        return ['v' => 1, 'manifest' => $manifest, 'entry' => $entry, 'scenes' => $this->scenes, 'tables' => $tables, 'art' => $art, 'anims' => $anims];
    }

    private function err(string $m, int $line = 0): void { $this->errors[] = $this->where . ($line ? ":$line" : '') . ": $m"; }

    /** Whitelist of what a package may contain. Returns rel path => absolute path. */
    private function scan(string $dir): array
    {
        $out = []; $total = 0;
        if (!is_dir($dir)) { $this->errors[] = 'not a door directory'; return []; }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
            if ($rel === 'compiled.json') continue;
            if ($f->isLink() || !$f->isFile()) { $this->errors[] = "$rel: not a regular file"; continue; }
            if (!preg_match('#^(door\.md|scenes/[a-z0-9_-]+\.md|data/[a-z0-9_-]+\.md|art/[a-z0-9_]+\.(ans|txt|anim))$#', $rel)) {
                $this->errors[] = "$rel: not allowed (only door.md, scenes/*.md, data/*.md, art/*.ans|txt|anim; lower-case names)"; continue;
            }
            if ($f->getSize() > self::LIMITS['file_kb'] * 1024) { $this->errors[] = "$rel: larger than " . self::LIMITS['file_kb'] . ' KB'; continue; }
            $total += $f->getSize(); $out[$rel] = $f->getPathname();
        }
        if (count($out) > self::LIMITS['files']) $this->errors[] = 'too many files';
        if ($total > self::LIMITS['total_kb'] * 1024) $this->errors[] = 'package too large';
        if (!isset($out['door.md'])) $this->errors[] = 'door.md (the manifest) is missing';
        ksort($out);
        return $out;
    }

    /** Scene/data source must be clean UTF-8 text: no escape or other control characters. */
    private function text(string $raw): array
    {
        if (!mb_check_encoding($raw, 'UTF-8')) { $this->err('file is not valid UTF-8'); return []; }
        $raw = str_replace(["\r\n", "\r"], "\n", preg_replace('/^\xEF\xBB\xBF/', '', $raw));
        if (preg_match('/[\x00-\x08\x0b-\x1f\x7f]|\xc2[\x80-\x9f]/', $raw)) { $this->err('control/escape characters are not allowed here; use |NN colour codes, or put raw ANSI in art/'); return []; }
        return explode("\n", str_replace("\t", '    ', $raw));
    }

    /** Art may carry real ANSI, but only colour and cursor sequences - nothing that can reprogram a terminal. */
    private function checkArt(string $raw): void
    {
        if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'CP437');
        $rest = preg_replace('/\x1b\[[0-9;]{0,16}[mHfABCDJKsu]/', '', $raw);
        if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x19\x1b-\x1f\x7f]|\xc2[\x80-\x9f]/', (string)$rest)) $this->err('contains escape sequences or control characters other than ANSI colour/cursor codes');
        if (substr_count($raw, "\n@frame") + 1 > self::LIMITS['frames']) $this->err('too many animation frames');
    }

    private function manifest(?string $path): array
    {
        $this->where = 'door.md';
        if ($path === null) return [];
        $lines = $this->text((string)file_get_contents($path)); $m = [];
        if (($lines[0] ?? '') !== '---') { $this->err('must start with a front-matter block between --- lines'); return []; }
        for ($i = 1; $i < count($lines) && $lines[$i] !== '---'; $i++) {
            if (trim($lines[$i]) === '') continue;
            if (!preg_match('/^([a-z]+):\s*(.*)$/', $lines[$i], $x)) { $this->err('bad front-matter line', $i + 1); continue; }
            $m[$x[1]] = mb_substr(trim($x[2], " \"'"), 0, 120);
        }
        foreach (['name', 'id', 'version', 'author', 'description'] as $k) if (($m[$k] ?? '') === '') $this->err("front matter needs '$k:'");
        if (isset($m['id']) && !preg_match('/^[a-z][a-z0-9-]{1,30}$/', $m['id'])) $this->err('id must be lower-case letters, digits and dashes');
        if (isset($m['entry']) && !preg_match(self::NAME, $m['entry'])) $this->err('bad entry scene name');
        return $m;
    }

    private function tablesFile(array $lines): array
    {
        $tables = []; $cur = null; $cols = null;
        foreach ($lines as $n => $l) {
            $l = trim($l);
            if (preg_match('/^#\s+(\S+)$/', $l, $m)) {
                if (!preg_match(self::NAME, $m[1])) $this->err('bad table name', $n + 1);
                $cur = $m[1]; $cols = null; $tables[$cur] = ['cols' => [], 'rows' => []]; continue;
            }
            if ($cur === null || $l === '' || $l[0] !== '|') continue;
            $cells = array_map('trim', explode('|', trim($l, '|')));
            if ($cols === null) { $cols = array_map('strtolower', $cells); $tables[$cur]['cols'] = $cols; continue; }
            if (preg_match('/^[\s|:-]+$/', $l)) continue;
            if (count($cells) !== count($cols)) { $this->err('row has ' . count($cells) . ' cells, header has ' . count($cols), $n + 1); continue; }
            if (count($tables[$cur]['rows']) >= self::LIMITS['rows']) { $this->err('too many rows', $n + 1); break; }
            $tables[$cur]['rows'][] = array_map(static fn($c) => is_numeric($c) ? $c + 0 : $c, $cells);
        }
        return $tables;
    }

    // ---------------------------------------------------------------- scenes
    private function scenesFile(array $lines): void
    {
        $name = null; $ins = []; $blocks = []; $menu = null; $file = $this->where;
        $finish = function () use (&$name, &$ins, &$blocks, &$menu): void {
            if ($name === null) return;
            if ($blocks || $menu !== null) $this->err("scene '$name' ends inside an unclosed @if/@while/@menu");
            $this->scenes[$name] = $ins; $ins = []; $blocks = []; $menu = null;
        };
        foreach ($lines as $idx => $line) {
            $n = $idx + 1; $at = "$file:$n";
            try {
                if (preg_match('/^#\s+(\S+)\s*$/', $line, $m)) {
                    $finish(); $name = $m[1];
                    if (!preg_match(self::NAME, $name)) throw new DoorError("bad scene name '$name' (lower-case letters, digits, _)");
                    if (isset($this->scenes[$name])) throw new DoorError("scene '$name' is defined twice");
                    continue;
                }
                $trim = trim($line);
                if ($name === null) { if ($trim !== '' && !str_starts_with($trim, '<!--')) throw new DoorError('text before the first "# scene" heading'); continue; }
                if (preg_match('/^<!--.*-->$/', $trim)) continue;
                if ($menu !== null) {                                    // inside @menu ... @end
                    if ($trim === '') continue;
                    if ($trim === '@end') { $ins[] = ['menu', $menu]; $menu = null; continue; }
                    if (!preg_match('/^(\S+)\s*->\s*(.+)$/', $trim, $m)) throw new DoorError('menu lines look like:  K -> scene');
                    $act = $this->target(trim($m[2]), $at);
                    foreach (explode(',', $m[1]) as $k) {
                        $k = strtoupper(trim($k));
                        if ($k !== '*' && $k !== 'ENTER' && $k !== 'SPACE' && mb_strlen($k) !== 1) throw new DoorError("bad menu key '$k'");
                        $menu[$k === 'SPACE' ? ' ' : $k] = $act;
                    }
                    continue;
                }
                if ($trim === '' || $trim[0] !== '@') { $ins[] = $this->textIns($line); continue; }
                [$cmd, $arg] = array_pad(preg_split('/\s+/', $trim, 2), 2, '');
                switch ($cmd) {
                    case '@rem': break;
                    case '@set':
                        if (!preg_match('/^(\S+)\s*(\+=|-=|=)\s*(.+)$/', $arg, $m)) throw new DoorError('@set looks like:  @set gold = gold + 5');
                        $v = $this->varName($m[1]); $e = Expr::parse($m[3]);
                        if ($m[2] !== '=') $e = ['b', $m[2][0], ['v', $v], $e];
                        $ins[] = ['set', $v, $e]; break;
                    case '@if': $ins[] = ['jf', Expr::parse($arg), -1]; $blocks[] = ['if', count($ins) - 1, []]; break;
                    case '@elif': case '@else':
                        $b = array_pop($blocks);
                        if (!$b || $b[0] !== 'if' || $b[1] === null) throw new DoorError("$cmd without a matching @if");
                        $ins[] = ['j', -1]; $b[2][] = count($ins) - 1; $ins[$b[1]][2] = count($ins);
                        if ($cmd === '@elif') { $ins[] = ['jf', Expr::parse($arg), -1]; $b[1] = count($ins) - 1; } else $b[1] = null;
                        $blocks[] = $b; break;
                    case '@while': $ins[] = ['jf', Expr::parse($arg), -1]; $blocks[] = ['while', count($ins) - 1, []]; break;
                    case '@end':
                        $b = array_pop($blocks) ?? throw new DoorError('@end without @if/@while/@menu');
                        if ($b[0] === 'while') { $ins[] = ['j', $b[1]]; $ins[$b[1]][2] = count($ins); break; }
                        if ($b[1] !== null) $ins[$b[1]][2] = count($ins);
                        foreach ($b[2] as $j) $ins[$j][1] = count($ins);
                        break;
                    case '@menu': if ($arg !== '') throw new DoorError('@menu takes no arguments'); $menu = []; break;
                    case '@goto': case '@call':
                        if (!preg_match(self::NAME, $arg)) throw new DoorError("$cmd needs a scene name");
                        $this->refs[] = [$arg, $at]; $ins[] = [substr($cmd, 1), $arg]; break;
                    case '@return': $ins[] = ['ret']; break;
                    case '@exit': $ins[] = ['exit']; break;
                    case '@pause': $ins[] = ['pause']; break;
                    case '@cls': $ins[] = ['cls']; break;
                    case '@key':
                        if (!preg_match('/^(\S+)(?:\s+"([^"]*)")?$/', $arg, $m)) throw new DoorError('@key looks like:  @key t.answer "YN"');
                        $ins[] = ['key', $this->varName($m[1]), strtoupper($m[2] ?? '')]; break;
                    case '@input': case '@inputnum':
                        if (!preg_match('/^(\S+)(?:\s+(\d+))?$/', $arg, $m)) throw new DoorError("$cmd looks like:  $cmd t.name 20");
                        $ins[] = ['in', $this->varName($m[1]), max(1, min(70, (int)($m[2] ?? ($cmd === '@input' ? 40 : 10)))), $cmd === '@inputnum']; break;
                    case '@art':
                        if (!preg_match(self::NAME, $arg)) throw new DoorError('@art needs the name of a file in art/ (without extension)');
                        $this->artRefs[] = ['art', $arg, $at]; $ins[] = ['art', $arg]; break;
                    case '@anim':
                        if (!preg_match('/^([a-z][a-z0-9_]*)(?:\s+(\d+))?(?:\s+(\d+))?$/', $arg, $m)) throw new DoorError('@anim looks like:  @anim flame [ms per frame] [loops]');
                        $this->artRefs[] = ['anim', $m[1], $at]; $ins[] = ['anim', $m[1], max(30, min(2000, (int)($m[2] ?? 120))), max(1, min(10, (int)($m[3] ?? 1)))]; break;
                    case '@delay':
                        if (!ctype_digit($arg)) throw new DoorError('@delay needs milliseconds');
                        $ins[] = ['delay', min(3000, (int)$arg)]; break;
                    case '@fx':
                        if (!preg_match('/^(shake|flash:(?:[0-9]|1[0-5]))$/', $arg)) throw new DoorError('@fx is "shake" or "flash:<colour 0-15>"');
                        $ins[] = ['fx', $arg]; break;
                    case '@news': $ins[] = ['news', Expr::parse($arg)]; break;
                    case '@shownews': $ins[] = ['shownews', max(1, min(40, (int)($arg ?: 15)))]; break;
                    default: throw new DoorError("unknown directive $cmd");
                }
            } catch (DoorError $e) { $this->errors[] = "$at: " . $e->getMessage(); }
        }
        $finish();
    }

    private function varName(string $v): string
    {
        $v = strtolower($v);
        if (preg_match('/^(u|sys)\./', $v)) throw new DoorError("$v is read-only");
        if (!preg_match(self::VAR, $v)) throw new DoorError("bad variable name '$v'");
        return $v;
    }

    private function target(string $t, string $at): array
    {
        if (in_array($t, ['return', 'exit', 'continue'], true)) return [$t];
        $kind = 'goto';
        if (str_starts_with($t, 'call ')) { $kind = 'call'; $t = trim(substr($t, 5)); }
        if (!preg_match(self::NAME, $t)) throw new DoorError("bad menu target '$t'");
        $this->refs[] = [$t, $at];
        return [$kind, $t];
    }

    /** Text line: {expr} interpolation, {{ and }} literal braces, **bold**, --- rule, trailing \ = no newline. */
    private function textIns(string $line): array
    {
        $nl = true;
        if (str_ends_with($line, '\\')) { $nl = false; $line = substr($line, 0, -1); }
        if (str_starts_with(ltrim($line), '\\@')) $line = preg_replace('/\\\\@/', '@', $line, 1);
        if (trim($line) === '---') $line = '|08' . str_repeat('─', 78) . '|07';
        $line = preg_replace('/\*\*(.+?)\*\*/', '|15$1|07', $line);
        $parts = []; $buf = ''; $n = strlen($line);
        for ($i = 0; $i < $n; $i++) {
            $c = $line[$i];
            if ($c === '{' && ($line[$i + 1] ?? '') === '{') { $buf .= '{'; $i++; continue; }
            if ($c === '}' && ($line[$i + 1] ?? '') === '}') { $buf .= '}'; $i++; continue; }
            if ($c !== '{') { $buf .= $c; continue; }
            $j = strpos($line, '}', $i);
            if ($j === false) throw new DoorError('unclosed { in text (write {{ for a literal brace)');
            if ($buf !== '') { $parts[] = $buf; $buf = ''; }
            $parts[] = Expr::parse(substr($line, $i + 1, $j - $i - 1));
            $i = $j;
        }
        if ($buf !== '') $parts[] = $buf;
        if (Ansi::vlen(preg_replace('/\{[^}]*\}/', '', $line)) > 80) $this->warnings[] = $this->where . ': text wider than 80 columns: ' . mb_substr(trim(Ansi::strip($line)), 0, 30) . '...';
        return ['t', $parts, $nl];
    }
}
