<?php

declare(strict_types=1);

namespace App\Indicators;

/**
 * STIX 2.1 patterning parser (ADR 0033). Checks the grammar, object type names and MATCHES regexes, not property
 * names (extensions keep them open), and returns a canonical form. Recursive descent over a token list, so the work
 * is linear in the pattern length; nesting and length are capped.
 */
final class StixPattern
{
    public const MAX_BYTES = 65536;

    private const MAX_DEPTH = 64;

    private const SCO_TYPES = [
        'artifact', 'autonomous-system', 'directory', 'domain-name', 'email-addr', 'email-message', 'file', 'ipv4-addr',
        'ipv6-addr', 'mac-addr', 'mutex', 'network-traffic', 'process', 'software', 'url', 'user-account',
        'windows-registry-key', 'x509-certificate',
    ];

    /** @var list<array{k: string, t: string, v: string, p: int}> */
    private array $tokens = [];

    private int $i = 0;

    private int $depth = 0;

    private function __construct(private readonly string $source) {}

    /** @throws InvalidStixPattern */
    public static function canonical(string $pattern): string
    {
        $parser = new self($pattern);
        $parser->tokens = $parser->lex();
        $out = $parser->observations();
        if ($parser->peek()['k'] !== 'eof') {
            $parser->fail('Expected end of pattern', $parser->peek());
        }

        return $out;
    }

    public static function validate(string $pattern): ?InvalidStixPattern
    {
        try {
            self::canonical($pattern);
        } catch (InvalidStixPattern $e) {
            return $e;
        }

        return null;
    }

    /** @return list<array{k: string, t: string, v: string, p: int}> */
    private function lex(): array
    {
        $s = $this->source;
        $n = strlen($s);
        if ($n > self::MAX_BYTES) {
            throw new InvalidStixPattern('Pattern is longer than '.self::MAX_BYTES.' bytes', 1);
        }
        if (! mb_check_encoding($s, 'UTF-8')) {
            throw new InvalidStixPattern('Pattern is not valid UTF-8', 1);
        }
        $out = [];
        $p = 0;
        while ($p < $n) {
            $c = $s[$p];
            if (ctype_space($c)) {
                $p++;

                continue;
            }
            $rest = substr($s, $p, 2);
            if (in_array($rest, ['!=', '<=', '>='], true)) {
                $out[] = ['k' => $rest, 't' => $rest, 'v' => $rest, 'p' => $p];
                $p += 2;
            } elseif (str_contains('[](),:.=<>*', $c)) {
                $out[] = ['k' => $c, 't' => $c, 'v' => $c, 'p' => $p];
                $p++;
            } elseif ($c === "'") {
                [$value, $end] = $this->quoted($p, true);
                $out[] = ['k' => 'str', 't' => substr($s, $p, $end - $p), 'v' => $value, 'p' => $p];
                $p = $end;
            } elseif (preg_match('/\G-?\d+(\.\d+)?/', $s, $m, 0, $p) === 1) {
                $out[] = ['k' => str_contains($m[0], '.') ? 'float' : 'int', 't' => $m[0], 'v' => $m[0], 'p' => $p];
                $p += strlen($m[0]);
            } elseif (preg_match('/\G[A-Za-z_][A-Za-z0-9_-]*/', $s, $m, 0, $p) === 1) {
                $word = $m[0];
                $after = $p + strlen($word);
                if (in_array($word, ['b', 'h', 't'], true) && ($s[$after] ?? '') === "'") {
                    [$value, $end] = $this->quoted($after, false);
                    $out[] = ['k' => ['b' => 'bin', 'h' => 'hex', 't' => 'ts'][$word], 't' => substr($s, $p, $end - $p), 'v' => $value, 'p' => $p];
                    $p = $end;
                } else {
                    $out[] = ['k' => 'word', 't' => $word, 'v' => $word, 'p' => $p];
                    $p = $after;
                }
            } else {
                throw new InvalidStixPattern('Unexpected character '.json_encode($c, JSON_UNESCAPED_UNICODE), $p + 1);
            }
        }
        $out[] = ['k' => 'eof', 't' => '', 'v' => '', 'p' => $n];

        return $out;
    }

    /** @return array{string, int} the unescaped value and the offset after the closing quote */
    private function quoted(int $start, bool $escapes): array
    {
        $s = $this->source;
        $n = strlen($s);
        $value = '';
        for ($p = $start + 1; $p < $n; $p++) {
            $c = $s[$p];
            if ($c === "'") {
                return [$value, $p + 1];
            }
            if ($escapes && $c === '\\') {
                $next = $s[$p + 1] ?? '';
                if ($next !== '\\' && $next !== "'") {
                    throw new InvalidStixPattern('Invalid escape sequence in string', $p + 1);
                }
                $value .= $next;
                $p++;

                continue;
            }
            $value .= $c;
        }
        throw new InvalidStixPattern('Unterminated string', $start + 1);
    }

    /** @return array{k: string, t: string, v: string, p: int} */
    private function peek(): array
    {
        return $this->tokens[$this->i];
    }

    /** @return array{k: string, t: string, v: string, p: int} */
    private function next(): array
    {
        $t = $this->tokens[$this->i];
        if ($t['k'] !== 'eof') {
            $this->i++;
        }

        return $t;
    }

    /** @param array{k: string, t: string, v: string, p: int} $at */
    private function fail(string $message, array $at): never
    {
        throw new InvalidStixPattern($message.($at['k'] === 'eof' ? ', found end of pattern' : ", found '{$at['t']}'"), $at['p'] + 1);
    }

    private function isWord(string $word): bool
    {
        $t = $this->peek();

        return $t['k'] === 'word' && $t['v'] === $word;
    }

    private function expect(string $kind): void
    {
        if ($this->peek()['k'] !== $kind) {
            $this->fail("Expected '{$kind}'", $this->peek());
        }
        $this->next();
    }

    private function expectWord(string $word): void
    {
        if (! $this->isWord($word)) {
            $this->fail("Expected {$word}", $this->peek());
        }
        $this->next();
    }

    private function enter(): void
    {
        if (++$this->depth > self::MAX_DEPTH) {
            $this->fail('Pattern is nested too deeply', $this->peek());
        }
    }

    private function observations(): string
    {
        $parts = [$this->observationsOr()];
        while ($this->isWord('FOLLOWEDBY')) {
            $this->next();
            $parts[] = $this->observationsOr();
        }

        return implode(' FOLLOWEDBY ', $parts);
    }

    private function observationsOr(): string
    {
        $parts = [$this->observationsAnd()];
        while ($this->isWord('OR')) {
            $this->next();
            $parts[] = $this->observationsAnd();
        }

        return implode(' OR ', $parts);
    }

    private function observationsAnd(): string
    {
        $parts = [$this->observation()];
        while ($this->isWord('AND')) {
            $this->next();
            $parts[] = $this->observation();
        }

        return implode(' AND ', $parts);
    }

    private function observation(): string
    {
        $t = $this->peek();
        if ($t['k'] === '[') {
            $this->next();
            $text = '['.$this->comparison().']';
            $this->expect(']');
        } elseif ($t['k'] === '(') {
            $this->next();
            $this->enter();
            $text = '('.$this->observations().')';
            $this->depth--;
            $this->expect(')');
        } else {
            $this->fail("Expected '[' or '('", $t);
        }
        while (true) {
            if ($this->isWord('WITHIN')) {
                $this->next();
                $text .= ' WITHIN '.$this->number(false).' SECONDS';
                $this->expectWord('SECONDS');
            } elseif ($this->isWord('REPEATS')) {
                $this->next();
                $text .= ' REPEATS '.$this->number(true).' TIMES';
                $this->expectWord('TIMES');
            } elseif ($this->isWord('START')) {
                $this->next();
                $start = $this->timestamp();
                $this->expectWord('STOP');
                $text .= ' START '.$start.' STOP '.$this->timestamp();
            } else {
                return $text;
            }
        }
    }

    private function number(bool $integer): string
    {
        $t = $this->peek();
        $ok = $t['k'] === 'int' || (! $integer && $t['k'] === 'float');
        if (! $ok || str_starts_with($t['v'], '-') || (float) $t['v'] <= 0) {
            $this->fail($integer ? 'Expected a positive integer' : 'Expected a positive number', $t);
        }

        return $this->next()['v'];
    }

    private function timestamp(): string
    {
        $t = $this->peek();
        if ($t['k'] !== 'ts') {
            $this->fail("Expected a timestamp such as t'2016-06-01T00:00:00Z'", $t);
        }
        $ok = preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(\.\d+)?Z$/', $t['v'], $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[4] < 24 && (int) $m[5] < 60 && (int) $m[6] <= 60;
        if (! $ok) {
            $this->fail('Invalid timestamp', $t);
        }
        $this->next();

        return "t'{$t['v']}'";
    }

    private function comparison(): string
    {
        $parts = [$this->comparisonAnd()];
        while ($this->isWord('OR')) {
            $this->next();
            $parts[] = $this->comparisonAnd();
        }

        return implode(' OR ', $parts);
    }

    private function comparisonAnd(): string
    {
        $parts = [$this->propertyTest()];
        while ($this->isWord('AND')) {
            $this->next();
            $parts[] = $this->propertyTest();
        }

        return implode(' AND ', $parts);
    }

    private function propertyTest(): string
    {
        if ($this->peek()['k'] === '(') {
            $this->next();
            $this->enter();
            $text = '('.$this->comparison().')';
            $this->depth--;
            $this->expect(')');

            return $text;
        }
        $not = '';
        if ($this->isWord('NOT') && ($this->tokens[$this->i + 1]['t'] ?? '') === 'EXISTS') {
            $this->next();
            $not = 'NOT ';
        }
        if ($this->isWord('EXISTS')) {
            $this->next();

            return $not.'EXISTS '.$this->path();
        }
        $path = $this->path();
        $negate = '';
        if ($this->isWord('NOT')) {
            $this->next();
            $negate = ' NOT';
        }
        $op = $this->peek();
        if (in_array($op['k'], ['=', '!=', '<', '<=', '>', '>='], true)) {
            $this->next();

            return $path.$negate.' '.$op['k'].' '.$this->constant();
        }
        if ($op['k'] === 'word') {
            switch ($op['v']) {
                case 'IN':
                    $this->next();

                    return $path.$negate.' IN '.$this->set();
                case 'LIKE':
                case 'ISSUBSET':
                case 'ISSUPERSET':
                    $this->next();

                    return $path.$negate.' '.$op['v'].' '.$this->string();
                case 'MATCHES':
                    $this->next();
                    $at = $this->peek();
                    $text = $this->string();
                    $this->regex($at);

                    return $path.$negate.' MATCHES '.$text;
            }
        }
        $this->fail('Expected a comparison operator', $op);
    }

    /** @param array{k: string, t: string, v: string, p: int} $at */
    private function regex(array $at): void
    {
        $re = $at['v'];
        if (str_contains($re, "\x01")) {
            $this->fail('Invalid regular expression', $at);
        }
        set_error_handler(static fn (): bool => true);
        try {
            $ok = preg_match("\x01{$re}\x01u", '') !== false;
        } finally {
            restore_error_handler();
        }
        if (! $ok) {
            $this->fail('Invalid regular expression', $at);
        }
    }

    private function path(): string
    {
        $t = $this->peek();
        $valid = $t['k'] === 'word' && (in_array($t['v'], self::SCO_TYPES, true) || preg_match('/^x-[a-z0-9]+(-[a-z0-9]+)*$/', $t['v']) === 1);
        if (! $valid) {
            $this->fail('Expected an object type such as file or ipv4-addr', $t);
        }
        $this->next();
        $this->expect(':');
        $text = $t['v'].':'.$this->property();
        while (true) {
            $k = $this->peek()['k'];
            if ($k === '.') {
                $this->next();
                $text .= '.'.$this->property();
            } elseif ($k === '[') {
                $this->next();
                $idx = $this->peek();
                if ($idx['k'] !== '*' && ! ($idx['k'] === 'int' && ! str_starts_with($idx['v'], '-'))) {
                    $this->fail("Expected a list index or '*'", $idx);
                }
                $this->next();
                $text .= '['.$idx['v'].']';
                $this->expect(']');
            } else {
                return $text;
            }
        }
    }

    private function property(): string
    {
        $t = $this->peek();
        if ($t['k'] !== 'str' && ! ($t['k'] === 'word' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $t['v']) === 1)) {
            $this->fail('Expected a property name (quote names with other characters)', $t);
        }
        $this->next();

        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $t['v']) === 1 ? $t['v'] : self::quote($t['v']);
    }

    private function string(): string
    {
        $t = $this->peek();
        if ($t['k'] !== 'str') {
            $this->fail('Expected a string', $t);
        }
        $this->next();

        return self::quote($t['v']);
    }

    private function set(): string
    {
        $this->expect('(');
        $items = [$this->constant()];
        while ($this->peek()['k'] === ',') {
            $this->next();
            $items[] = $this->constant();
        }
        $this->expect(')');

        return '('.implode(', ', $items).')';
    }

    private function constant(): string
    {
        $t = $this->peek();
        switch ($t['k']) {
            case 'str':
                return $this->string();
            case 'int':
            case 'float':
                $this->next();

                return $t['v'];
            case 'ts':
                return $this->timestamp();
            case 'hex':
                if (preg_match('/^([0-9a-fA-F]{2})*$/', $t['v']) !== 1) {
                    $this->fail('Invalid hex constant', $t);
                }
                $this->next();

                return "h'{$t['v']}'";
            case 'bin':
                if (preg_match('/^([A-Za-z0-9+\/]{4})*([A-Za-z0-9+\/]{2}==|[A-Za-z0-9+\/]{3}=)?$/', $t['v']) !== 1) {
                    $this->fail('Invalid base64 constant', $t);
                }
                $this->next();

                return "b'{$t['v']}'";
            case 'word':
                if (in_array(strtolower($t['v']), ['true', 'false'], true)) {
                    $this->next();

                    return strtolower($t['v']);
                }
        }
        $this->fail('Expected a constant', $t);
    }

    private static function quote(string $value): string
    {
        return "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $value)."'";
    }
}
