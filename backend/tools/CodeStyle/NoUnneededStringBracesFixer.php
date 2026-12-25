<?php

declare(strict_types=1);

namespace tools\CodeStyle;

use PhpCsFixer\Fixer\FixerInterface;
use PhpCsFixer\FixerDefinition\CodeSample;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\CT;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;

use function count;
use function preg_match;
use function str_ends_with;

use const T_CURLY_OPEN;
use const T_DOLLAR_OPEN_CURLY_BRACES;
use const T_ENCAPSED_AND_WHITESPACE;
use const T_NULLSAFE_OBJECT_OPERATOR;
use const T_OBJECT_OPERATOR;
use const T_STRING;
use const T_STRING_VARNAME;
use const T_VARIABLE;

/**
 * Removes the braces around a variable or a single property in an interpolated string when the
 * plain form means the same: `"role {$name}"` becomes `"role $name"`, `"{$user->email}"` becomes
 * `"$user->email"`, and the deprecated `"${name}"` becomes `"$name"`. Braces stay around array
 * access, chains, calls, and a variable followed by a character that would change what it reads
 * (`"{$count}th"`, `"{$a}[0]"`, `"{$a}->b"`). See docs/php-conventions.md, A2.
 */
final class NoUnneededStringBracesFixer implements FixerInterface
{
    public function getName(): string
    {
        return 'App/no_unneeded_string_braces';
    }

    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition(
            'Interpolated variables and single properties are written without braces when the braces change nothing.',
            [new CodeSample("<?php\n\$a = \"removed role {\$name} from {\$user->email}\";\n")],
        );
    }

    /**
     * @param Tokens<Token> $tokens
     */
    public function isCandidate(Tokens $tokens): bool
    {
        return $tokens->isAnyTokenKindsFound([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]);
    }

    public function isRisky(): bool
    {
        return false;
    }

    public function getPriority(): int
    {
        return 0;
    }

    public function supports(SplFileInfo $file): bool
    {
        return true;
    }

    /**
     * @param Tokens<Token> $tokens
     */
    public function fix(SplFileInfo $file, Tokens $tokens): void
    {
        for ($index = count($tokens) - 1; $index >= 0; --$index) {
            $token = $tokens[$index];
            if ($token->isGivenKind(T_CURLY_OPEN)) {
                $this->fixCurly($tokens, $index);
            } elseif ($token->isGivenKind(T_DOLLAR_OPEN_CURLY_BRACES)) {
                $this->fixDollarCurly($tokens, $index);
            }
        }
    }

    /**
     * `{$name}` and `{$object->property}`.
     * @param Tokens<Token> $tokens
     */
    private function fixCurly(Tokens $tokens, int $open): void
    {
        $variable = $tokens[$open + 1]->isGivenKind(T_VARIABLE);
        $property = $variable
            && $tokens[$open + 2]->isGivenKind([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])
            && $tokens[$open + 3]->isGivenKind(T_STRING);
        $close = $open + ($property ? 4 : 2);
        $plain = $variable && $tokens[$close]->isGivenKind(CT::T_CURLY_CLOSE);
        if (!$plain || !$this->safeBefore($tokens, $open) || !$this->safeAfter($tokens, $close)) {
            return;
        }

        $tokens->clearAt($close);
        $tokens->clearAt($open);
    }

    /**
     * The deprecated `${name}`.
     * @param Tokens<Token> $tokens
     */
    private function fixDollarCurly(Tokens $tokens, int $open): void
    {
        $close = $open + 2;
        if (
            !isset($tokens[$close])
            || !$tokens[$open + 1]->isGivenKind(T_STRING_VARNAME)
            || !$tokens[$close]->isGivenKind(CT::T_DOLLAR_CLOSE_CURLY_BRACES)
            || !$this->safeAfter($tokens, $close)
        ) {
            return;
        }

        $tokens->overrideRange($open, $close, [new Token([T_VARIABLE, '$' . $tokens[$open + 1]->getContent()])]);
    }

    /**
     * A literal `{` right before would turn `{$name` back into the braced form.
     * @param Tokens<Token> $tokens
     */
    private function safeBefore(Tokens $tokens, int $open): bool
    {
        $before = $tokens[$open - 1];

        return !$before->isGivenKind(T_ENCAPSED_AND_WHITESPACE)
            || !str_ends_with($before->getContent(), '{') && !str_ends_with($before->getContent(), '\\');
    }

    /**
     * Text that would extend the name or start an array access or a property read.
     * @param Tokens<Token> $tokens
     */
    private function safeAfter(Tokens $tokens, int $close): bool
    {
        $after = $tokens[$close + 1];

        return !$after->isGivenKind(T_ENCAPSED_AND_WHITESPACE)
            || preg_match('/^(?:[A-Za-z0-9_\x80-\xff]|\[|->|\?->)/', $after->getContent()) !== 1;
    }
}
