<?php
declare(strict_types=1);
namespace NN\Door;

/**
 * DoorScript expressions: tokenizer, Pratt-style parser (to a JSON-able AST) and evaluator.
 * AST nodes: ['n',num] ['s',str] ['v',name] ['c',fn,[args]] ['b',op,l,r] ['u',op,x]
 * There is no way to reach PHP from here: names resolve only through the two callbacks given to ev().
 */
final class Expr
{
    /** function name => [min args, max args] */
    public const FUNCS = [
        'rand' => [2, 2], 'chance' => [1, 1], 'min' => [2, 8], 'max' => [2, 8], 'abs' => [1, 1], 'int' => [1, 1], 'round' => [1, 1], 'clamp' => [3, 3],
        'len' => [1, 1], 'upper' => [1, 1], 'lower' => [1, 1], 'pad' => [2, 2], 'lpad' => [2, 2], 'center' => [2, 2], 'str' => [1, 1], 'num' => [1, 1],
        'substr' => [2, 3], 'repeat' => [2, 2], 'iif' => [3, 3], 'has' => [1, 1],
        'rows' => [1, 1], 'cell' => [3, 3],
        'pcount' => [0, 0], 'ptop' => [2, 2], 'pget' => [2, 2], 'pset' => [3, 3], 'pname' => [1, 1], 'pfind' => [1, 1],
    ];
    private const BIN = ['or' => 1, 'and' => 2, '==' => 4, '!=' => 4, '<' => 4, '<=' => 4, '>' => 4, '>=' => 4, '+' => 5, '-' => 5, '*' => 6, '/' => 6, '//' => 6, '%' => 6];

    /** Deepest AST a single expression may have. Keeps the compiled door well inside json_encode's nesting limit. */
    public const MAX_DEPTH = 200;

    private array $t = [];
    private int $i = 0;
    private int $nest = 0;

    public static function parse(string $src): array
    {
        $p = new self();
        $p->t = self::lex($src);
        $ast = $p->expr(0);
        if ($p->i < count($p->t)) throw new DoorError("unexpected '" . $p->t[$p->i][1] . "' in expression");
        if (self::depth($ast) > self::MAX_DEPTH) throw new DoorError('expression is too long or too deeply nested - split it over several @set lines');
        return $ast;
    }

    /** Height of an AST, measured without recursion (a long a+b+c+... chain is as deep as it is long). */
    private static function depth(array $ast): int
    {
        $max = 0; $todo = [[$ast, 1]];
        while ($todo) {
            [$n, $d] = array_pop($todo); $max = max($max, $d);
            if ($n[0] === 'b') { $todo[] = [$n[2], $d + 1]; $todo[] = [$n[3], $d + 1]; }
            elseif ($n[0] === 'u') $todo[] = [$n[2], $d + 1];
            elseif ($n[0] === 'c') foreach ($n[2] as $x) $todo[] = [$x, $d + 1];
        }
        return $max;
    }

    private static function lex(string $s): array
    {
        $out = []; $n = strlen($s); $i = 0;
        while ($i < $n) {
            $c = $s[$i];
            if (ctype_space($c)) { $i++; continue; }
            if (ctype_digit($c)) {
                preg_match('/\G\d+(\.\d+)?/', $s, $m, 0, $i); $i += strlen($m[0]);
                $out[] = ['n', str_contains($m[0], '.') ? (float)$m[0] : (int)$m[0]]; continue;
            }
            if ($c === '"') {
                $j = $i + 1; $str = '';
                while (true) {
                    if ($j >= $n) throw new DoorError('unterminated string');
                    if ($s[$j] === '\\' && $j + 1 < $n) { $str .= $s[$j + 1] === 'n' ? "\n" : $s[$j + 1]; $j += 2; continue; }
                    if ($s[$j] === '"') break;
                    $str .= $s[$j++];
                }
                $out[] = ['s', $str]; $i = $j + 1; continue;
            }
            if (preg_match('/\G[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?/', $s, $m, 0, $i)) {
                $i += strlen($m[0]); $w = strtolower($m[0]);
                $out[] = in_array($w, ['and', 'or', 'not'], true) ? ['o', $w] : ['id', $w]; continue;
            }
            foreach (['==', '!=', '<=', '>=', '//', '<', '>', '+', '-', '*', '/', '%', '(', ')', ','] as $op) {
                if (substr($s, $i, strlen($op)) === $op) { $out[] = ['o', $op]; $i += strlen($op); continue 2; }
            }
            throw new DoorError("unexpected character '$c' in expression");
        }
        return $out;
    }

    private function peek(?string $v = null): bool { return isset($this->t[$this->i]) && $this->t[$this->i][0] === 'o' && ($v === null || $this->t[$this->i][1] === $v); }
    private function want(string $v): void { if (!$this->peek($v)) throw new DoorError("expected '$v' in expression"); $this->i++; }

    private function expr(int $minPrec): array
    {
        $l = $this->unary();
        while ($this->peek() && isset(self::BIN[$op = $this->t[$this->i][1]]) && self::BIN[$op] > $minPrec) {
            $this->i++;
            $l = ['b', $op, $l, $this->expr(self::BIN[$op])];
        }
        return $l;
    }
    private function unary(): array
    {
        if (++$this->nest > 4 * self::MAX_DEPTH) throw new DoorError('expression is too deeply nested');
        try { return $this->operand(); } finally { $this->nest--; }
    }
    private function operand(): array
    {
        if ($this->peek('not')) { $this->i++; return ['u', 'not', $this->expr(3)]; }
        if ($this->peek('-')) { $this->i++; return ['u', '-', $this->unary()]; }
        $tok = $this->t[$this->i++] ?? throw new DoorError('expression ended unexpectedly');
        if ($tok[0] === 'n' || $tok[0] === 's') return $tok;
        if ($tok[0] === 'o' && $tok[1] === '(') { $e = $this->expr(0); $this->want(')'); return $e; }
        if ($tok[0] === 'id') {
            if (!$this->peek('(')) return ['v', $tok[1]];
            $this->i++; $args = [];
            if (!$this->peek(')')) { do { $args[] = $this->expr(0); } while ($this->peek(',') && ++$this->i); }
            $this->want(')');
            $f = self::FUNCS[$tok[1]] ?? throw new DoorError("unknown function {$tok[1]}()");
            if (count($args) < $f[0] || count($args) > $f[1]) throw new DoorError("{$tok[1]}() takes " . ($f[0] === $f[1] ? $f[0] : "$f[0]-$f[1]") . ' argument(s)');
            return ['c', $tok[1], $args];
        }
        throw new DoorError("unexpected '{$tok[1]}' in expression");
    }

    // ------------------------------------------------------------ evaluation
    public static function truthy(mixed $v): bool { return is_string($v) ? $v !== '' : $v != 0; }
    public static function num(mixed $v): int|float
    {
        if (is_string($v)) $v = is_numeric($v) ? $v + 0 : 0;
        if (is_float($v) && (is_nan($v) || is_infinite($v))) return 0;
        return max(-1e15, min(1e15, $v));
    }
    public static function str(mixed $v): string
    {
        if (is_float($v)) return floor($v) == $v ? (string)(int)$v : (string)round($v, 2);
        return (string)$v;
    }

    /** @param callable(string):mixed $var  @param callable(string,array):mixed $call */
    public static function ev(array $n, callable $var, callable $call): mixed
    {
        switch ($n[0]) {
            case 'n': case 's': return $n[1];
            case 'v': return $var($n[1]);
            case 'c':
                if ($n[1] === 'iif') return self::ev(self::truthy(self::ev($n[2][0], $var, $call)) ? $n[2][1] : $n[2][2], $var, $call);
                return $call($n[1], array_map(static fn($a) => self::ev($a, $var, $call), $n[2]));
            case 'u':
                $x = self::ev($n[2], $var, $call);
                return $n[1] === 'not' ? (int)!self::truthy($x) : -self::num($x);
            case 'b':
                $op = $n[1]; $l = self::ev($n[2], $var, $call);
                if ($op === 'and') return self::truthy($l) ? (int)self::truthy(self::ev($n[3], $var, $call)) : 0;
                if ($op === 'or') return self::truthy($l) ? 1 : (int)self::truthy(self::ev($n[3], $var, $call));
                $r = self::ev($n[3], $var, $call);
                if ($op === '+' && (is_string($l) || is_string($r))) return mb_substr(self::str($l) . self::str($r), 0, 4000);
                if (in_array($op, ['==', '!=', '<', '<=', '>', '>='], true)) {
                    $c = (is_string($l) && !is_numeric($l)) || (is_string($r) && !is_numeric($r)) ? strcmp(self::str($l), self::str($r)) : self::num($l) <=> self::num($r);
                    return (int)match ($op) { '==' => $c === 0, '!=' => $c !== 0, '<' => $c < 0, '<=' => $c <= 0, '>' => $c > 0, '>=' => $c >= 0 };
                }
                $a = self::num($l); $b = self::num($r);
                return self::num(match ($op) {
                    '+' => $a + $b, '-' => $a - $b, '*' => $a * $b,
                    '/' => $b == 0 ? 0 : $a / $b, '//' => $b == 0 ? 0 : (int)floor($a / $b), '%' => (int)$b === 0 ? 0 : (int)$a % (int)$b,
                });
        }
        throw new DoorError('bad expression node');
    }
}
