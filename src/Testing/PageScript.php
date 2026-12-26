<?php

namespace Shree\AdminTables\Testing;

/**
 * Reads the DataTables calls out of a view's text, for AsksAdminTables. It follows brackets, strings and comments, so the
 * layout of the script does not matter. It does not run the script: options kept in a variable cannot be read.
 *
 * @internal
 */
final class PageScript
{
    /** @return array<int, string|null> the options object of every table in the view, or null where it is not written in the call */
    public static function tables(string $view): array
    {
        $view = preg_replace(['/\{\{--.*?--\}\}/s', '/<!--.*?-->/s'], '', $view);
        preg_match_all('/(\bnew\s+(?:\$\.fn\.)?|\.)[dD]ataTable\s*\(/', $view, $calls, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        $tables = [];

        foreach ($calls as [[$call, $at], [$before]]) {
            $line = substr($view, 0, $at);
            if (preg_match('~(?<!:)//[^\n]*$|\n\s*/?\*[^\n]*$~', $line)) {
                continue; // commented out
            }

            // $('#t').DataTable({...}) or new DataTable('#t', {...})
            $rest = substr($view, $at + strlen($call));
            $arguments = self::parts($rest);
            $options = $arguments[str_starts_with($before, 'new') ? 1 : 0] ?? '';

            // Without options it asks for a table that is there already.
            if ($options !== '' || ($arguments === [] && ! str_starts_with(ltrim($rest), ')'))) {
                $tables[] = str_starts_with($options, '{') ? $options : null;
            }
        }

        return $tables;
    }

    /** The value of one of an object's own options, as it is written. Null when the object does not have it. */
    public static function option(string $object, string $name): ?string
    {
        foreach (self::parts(substr($object, 1)) as $part) {
            if (preg_match('/^([\'"]?)'.preg_quote($name, '/').'\1\s*:\s*(.*)$/s', $part, $found)) {
                return $found[2];
            }
        }

        return null;
    }

    /** The text of a value that is a plain string, or null. */
    public static function text(?string $value): ?string
    {
        return preg_match('/^([\'"`])(.*)\1$/s', $value ?? '', $found) ? $found[2] : null;
    }

    /**
     * The comma-separated parts up to the bracket that closes the text, without comments.
     *
     * @return array<int, string>
     */
    public static function parts(string $text): array
    {
        $parts = [];
        $part = '';
        $depth = 0;

        // Strings, comments and regular expressions are taken whole: a bracket or a quote in them means nothing.
        $tokens = '~\G(?:(?<skip>//[^\n]*|/\*.*?\*/)|(?<whole>"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|`(?:[^`\\\\]|\\\\.)*`)'
            .'|(?<regex>/(?:[^/\\\\\n\[]|\\\\.|\[(?:[^\]\\\\\n]|\\\\.)*\])+/\w*)|(?<char>.))~s';

        for ($at = 0; $at < strlen($text) && preg_match($tokens, $text, $token, PREG_UNMATCHED_AS_NULL, $at); $at += strlen($token[0])) {
            // After a value, a slash divides.
            if ($token['regex'] !== null && ! preg_match('/(?:^|[(,=:\[!&|?{};>]|\breturn)\s*$/', $part)) {
                $token = [0 => '/', 'skip' => null, 'char' => '/'];
            }
            if ($token['skip'] !== null) {
                continue;
            }

            $char = $token['char'];
            if ($depth === 0 && in_array($char, [',', ')', ']', '}'], true)) {
                $parts[] = trim($part);
                $part = '';
                if ($char !== ',') {
                    return array_values(array_filter($parts, fn (string $part) => $part !== ''));
                }

                continue;
            }

            $depth += match ($char) {
                '(', '[', '{' => 1,
                ')', ']', '}' => -1,
                default => 0,
            };
            $part .= $token[0];
        }

        // Nothing closes it, so it was not understood.
        return [];
    }
}
