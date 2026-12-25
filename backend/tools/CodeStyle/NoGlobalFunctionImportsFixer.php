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

/**
 * Deletes `use function strlen;` and `use const PHP_EOL;` for global functions and constants, so
 * they're called plainly (`strlen()`), as PHP resolves them anyway. It runs before
 * `global_namespace_import`, which would otherwise turn them into `\strlen()` in the same pass.
 * Namespaced and aliased imports stay. See docs/php-conventions.md, A1.
 */
final class NoGlobalFunctionImportsFixer implements FixerInterface
{
    public function getName(): string
    {
        return 'App/no_global_function_imports';
    }

    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition(
            'Global functions and constants are not imported.',
            [new CodeSample("<?php\nnamespace App;\n\nuse function strlen;\n\nstrlen('a');\n")],
        );
    }

    /**
     * @param Tokens<Token> $tokens
     */
    public function isCandidate(Tokens $tokens): bool
    {
        return $tokens->isAnyTokenKindsFound([CT::T_FUNCTION_IMPORT, CT::T_CONST_IMPORT]);
    }

    public function isRisky(): bool
    {
        return false;
    }

    // Before global_namespace_import (0) and no_unused_imports (-10).
    public function getPriority(): int
    {
        return 10;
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
            if (!$tokens[$index]->isGivenKind(T_USE)) {
                continue;
            }

            $kind = $tokens->getNextMeaningfulToken($index);
            if ($kind === null || !$tokens[$kind]->isGivenKind([CT::T_FUNCTION_IMPORT, CT::T_CONST_IMPORT])) {
                continue;
            }

            $end = $tokens->getNextTokenOfKind($kind, [';']);
            if ($end !== null && $this->onlyGlobalNames($tokens, $kind + 1, $end - 1)) {
                $this->remove($tokens, $index, $end);
            }
        }
    }

    /**
     * Plain global names, optionally with a leading `\`, separated by commas: no alias, no group.
     * @param Tokens<Token> $tokens
     */
    private function onlyGlobalNames(Tokens $tokens, int $from, int $to): bool
    {
        $afterName = false;
        for ($i = $from; $i <= $to; ++$i) {
            $token = $tokens[$i];
            if ($token->isWhitespace()) {
                continue;
            }
            if ($token->equals(',')) {
                $afterName = false;
            } elseif ($token->isGivenKind(T_STRING) && !$afterName) {
                $afterName = true;
            } elseif (!$token->isGivenKind(T_NS_SEPARATOR) || $afterName) {
                // An alias, a group, or a namespace path (`Foo\bar`).
                return false;
            }
        }

        return true;
    }

    /**
     * The statement and the whitespace after it; the whitespace before it now leads to what follows.
     * @param Tokens<Token> $tokens
     */
    private function remove(Tokens $tokens, int $start, int $end): void
    {
        $tokens->clearRange($start, $end);
        if (isset($tokens[$end + 1]) && $tokens[$end + 1]->isWhitespace() && $tokens[$start - 1]->isWhitespace()) {
            $tokens->clearAt($end + 1);
        }
    }
}
