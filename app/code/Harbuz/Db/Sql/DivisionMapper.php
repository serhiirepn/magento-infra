<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\Db\Sql;

/**
 * Makes "a / b" behave as in MySQL
 *
 * MySQL returns NULL for a division by zero and a decimal for two integers; PostgreSQL raises an error and truncates
 * to an integer. Both are solved at the divisor: a / b => a / NULLIF((b)::numeric, 0).
 *
 * A number as the divisor (price / 100) is left as is: it is not zero, and core divides decimals by it. So is a
 * divisor that is not a column, call, placeholder, literal or parenthesized expression (e.g. CASE ... END).
 */
class DivisionMapper
{
    /**
     * A slash outside of literals, quoted identifiers and comments; a quick check, so that most SQL is not scanned
     */
    private const SLASH_CHECK = '~(?:\b[Ee]\'(?:[^\'\\\\]|\\\\.)*+\'|\'[^\']*+\'|"[^"]*+"|--[^\n]*+|/\*.*?\*/)(*SKIP)(*FAIL)|/~s';

    private const NAME = '(?:"(?:[^"]|"")*"|[A-Za-z_][\w$]*)';

    /**
     * @var Scanner
     */
    private $scanner;

    /**
     * @param Scanner|null $scanner
     */
    public function __construct(?Scanner $scanner = null)
    {
        $this->scanner = $scanner ?? new Scanner();
    }

    /**
     * Rewrite the divisions of an SQL statement
     *
     * @param string $sql
     * @return string
     */
    public function map(string $sql): string
    {
        // false: the check hit a PCRE limit, scan to be sure
        if (strpos($sql, '/') === false || preg_match(self::SLASH_CHECK, $sql) === 0) {
            return $sql;
        }
        $result = '';
        $length = strlen($sql);
        $i = 0;
        while ($i < $length) {
            $end = $this->scanner->verbatimEnd($sql, $i);
            if ($end === null && $sql[$i] === '/') {
                $start = $i + 1 + strspn($sql, " \t\r\n", $i + 1);
                $operandEnd = $this->operandEnd($sql, $start);
                if ($operandEnd !== null) {
                    $operand = $this->map(substr($sql, $start, $operandEnd - $start));
                    $result .= substr($sql, $i, $start - $i) . sprintf('NULLIF((%s)::numeric, 0)', $operand);
                    $i = $operandEnd;
                    continue;
                }
            }
            $end = $end ?? $i + 1;
            $result .= substr($sql, $i, $end - $i);
            $i = $end;
        }
        return $result;
    }

    /**
     * Get the end offset of the divisor starting at an offset, null if it is to be left as is
     *
     * @param string $sql
     * @param int $offset
     * @return int|null
     */
    private function operandEnd(string $sql, int $offset)
    {
        $char = $sql[$offset] ?? '';
        if ($char === '(') {
            $end = $this->closingEnd($sql, $offset);
        } elseif ($char === "'") {
            $end = $this->scanner->verbatimEnd($sql, $offset);
        } elseif (preg_match('/\G(?:\?|:[A-Za-z_]\w*)/', $sql, $matches, 0, $offset)) {
            $end = $offset + strlen($matches[0]);
        } elseif (preg_match('/\G' . self::NAME . '(?:\.' . self::NAME . ')*/', $sql, $matches, 0, $offset)
            && !preg_match('/^(?:CASE|INTERVAL|SELECT|NOT|ARRAY)$/i', $matches[0])
        ) {
            $end = $offset + strlen($matches[0]);
            $next = $end + strspn($sql, " \t\r\n", $end);
            $end = ($sql[$next] ?? '') === '(' ? $this->closingEnd($sql, $next) : $end;
        } else {
            return null;
        }
        if ($end === null || preg_match('/\G\s*(?:OVER|FILTER|WITHIN)\b/i', $sql, $matches, 0, $end)) {
            return null;
        }
        // Casts belong to the divisor: b::numeric(12,4)
        preg_match('/\G(?:::\w+(?:\s*\(\s*\d+(?:\s*,\s*\d+)?\s*\))?)*/', $sql, $matches, 0, $end);
        return $end + strlen($matches[0]);
    }

    /**
     * Get the offset after the parenthesis that closes the one at an offset, null if there is none
     *
     * @param string $sql
     * @param int $offset
     * @return int|null
     */
    private function closingEnd(string $sql, int $offset)
    {
        $depth = 0;
        $length = strlen($sql);
        while ($offset < $length) {
            $verbatimEnd = $this->scanner->verbatimEnd($sql, $offset);
            if ($verbatimEnd !== null) {
                $offset = $verbatimEnd;
                continue;
            }
            if ($sql[$offset] === '(') {
                $depth++;
            } elseif ($sql[$offset] === ')' && --$depth === 0) {
                return $offset + 1;
            }
            $offset++;
        }
        return null;
    }
}
