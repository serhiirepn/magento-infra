<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\Db\Sql;

/**
 * Makes a column or number that is used as a condition a boolean, e.g. "WHERE (entity_id)", "a.required AND b = 0"
 *
 * MySQL takes the leading number of a value and treats non-zero as true; PostgreSQL requires a boolean. The type of
 * the column is not known here, so its text is compared with a pattern that works for numbers, text and booleans.
 * NULL stays NULL.
 *
 * Only a whole operand of WHERE, HAVING, ON, AND, OR and NOT is rewritten. "CASE WHEN a THEN" is left as is: it is
 * a value in "CASE x WHEN a THEN", and getCheckSql() handles the other form. Calls are left as is, too; for
 * aggregates see FunctionMapper.
 */
class ConditionMapper
{
    /**
     * Statements with conditions; in DDL a name after ON is a table
     */
    private const STATEMENT_CHECK = '/^[\s(]*(?:SELECT|INSERT|UPDATE|DELETE|WITH|EXPLAIN)\b/i';

    private const NAME = '(?:"(?:[^"]++|"")*+"|[\w$]++)(?:\s*\.\s*(?:"(?:[^"]++|"")*+"|[\w$]++))*+';

    /**
     * What may follow a whole condition
     */
    private const END = '(?:\z|[);,]|(?:AND|OR|THEN|AS|WHERE|GROUP|HAVING|ORDER|LIMIT|OFFSET|UNION|EXCEPT|INTERSECT|FOR'
        . '|WINDOW|RETURNING|JOIN|INNER|LEFT|RIGHT|FULL|CROSS|NATURAL)\b)';

    /**
     * A quick check on the unmasked SQL, so that most statements are not scanned
     */
    private const CHECK = '/\b(?:WHERE|HAVING|ON|AND|OR|NOT)\b[\s(]*+' . self::NAME . '[\s)]*+(?<=[\s)"\w$])(?:'
        . self::END . '|(?<=\))\z)|(?:\bWHEN\b|\()\s*' . self::NAME . '[\s)]*(?:AND|OR)\b/i';

    /**
     * A name in the masked SQL, where quoted identifiers are plain words; possessive, so that "sales_order" is not
     * read as "sales_" and ORDER
     */
    private const OPERAND_PATTERN = '/(?:\b(?:WHERE|HAVING|ON|AND|OR|NOT|WHEN)\b|\()[\s(]*\K(?<![\w$.])'
        . '[\w$]++(?:\s*\.\s*[\w$]++)*+(?=[\s)]*' . self::END . ')/i';

    private const KEYWORDS = '/^(?:NULL|TRUE|FALSE|UNKNOWN|DEFAULT|SELECT|DISTINCT|ALL|CASE|END|NOT|EXISTS'
        . '|CURRENT_(?:DATE|TIME|TIMESTAMP|USER)|LOCALTIME|LOCALTIMESTAMP)$/i';

    /**
     * Text of a non-zero number (also with text after it), or of the boolean true
     */
    private const TRUE_PATTERN = '^( *[-+]*[0-9.]*[1-9]|true$)';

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
     * Rewrite the columns and numbers used as conditions in an SQL statement
     *
     * @param string $sql
     * @return string
     */
    public function map(string $sql): string
    {
        // false: the check hit a PCRE limit, scan to be sure
        if (!preg_match(self::STATEMENT_CHECK, $sql) || preg_match(self::CHECK, $sql) === 0) {
            return $sql;
        }
        $masked = $this->scanner->mask($sql, 'x');
        if (!preg_match_all(self::OPERAND_PATTERN, $masked, $matches, PREG_OFFSET_CAPTURE)) {
            return $sql;
        }
        foreach (array_reverse($matches[0]) as list($match, $offset)) {
            $length = strlen($match);
            $operand = substr($sql, $offset, $length);
            // Masked literals and comments look like names
            if (preg_match('/^' . self::NAME . '$/', $operand)
                && !preg_match(self::KEYWORDS, $operand)
                && $this->isCondition(substr($masked, 0, $offset), substr($masked, $offset + $length))
            ) {
                $condition = sprintf("((%s)::text ~ '%s')", $operand, self::TRUE_PATTERN);
                $sql = substr_replace($sql, $condition, $offset, $length);
            }
        }
        return $sql;
    }

    /**
     * Check whether the operand between two parts of the masked SQL is a whole condition
     *
     * @param string $before
     * @param string $after
     * @return bool
     */
    private function isCondition(string $before, string $after): bool
    {
        $before = rtrim($before);
        $after = ltrim($after);
        // Parentheses around the operand only: "WHERE (entity_id)"
        while (substr($before, -1) === '(' && ($after[0] ?? '') === ')') {
            $before = rtrim(substr($before, 0, -1));
            $after = ltrim(substr($after, 1));
        }
        if (!preg_match('/^' . self::END . '/i', $after)
            || !preg_match('/(?:\b(WHERE|HAVING|ON|AND|OR|NOT|WHEN)|\()$/i', $before, $matches)
        ) {
            return false;
        }
        $keyword = strtoupper($matches[1] ?? '');
        if ($keyword === '' || $keyword === 'WHEN') {
            return (bool)preg_match('/^(?:AND|OR)\b/i', $after);
        }
        return $keyword !== 'AND' || !$this->scanner->endsInBetween(substr($before, 0, -3));
    }
}
