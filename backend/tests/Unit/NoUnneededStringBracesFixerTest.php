<?php

declare(strict_types=1);

namespace tests\Unit;

use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;
use tests\Support\TestCase;
use tools\CodeStyle\NoUnneededStringBracesFixer;

final class NoUnneededStringBracesFixerTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    private static function fixed(): iterable
    {
        yield 'a variable' => ['"removed role {$name}"', '"removed role $name"'];
        yield 'a property' => ['"to {$user->email}."', '"to $user->email."'];
        yield 'a nullsafe property' => ['"{$user?->email}"', '"$user?->email"'];
        yield 'several' => ['"{$a}: {$b}"', '"$a: $b"'];
        yield 'next to a variable' => ['"{$a}$b"', '"$a$b"'];
        yield 'before a slash' => ['"/api/items/{$id}/tags"', '"/api/items/$id/tags"'];
        yield 'the deprecated form' => ['"hello ${name}!"', '"hello $name!"'];
        yield 'a heredoc' => ["<<<TXT\n{\$name} here\nTXT", "<<<TXT\n\$name here\nTXT"];
        yield 'a backtick string' => ['`ls {$dir}`', '`ls $dir`'];
    }

    /** @return iterable<string, array{string}> */
    private static function kept(): iterable
    {
        yield 'array access' => ['"{$row[\'id\']}"'];
        yield 'a chain' => ['"{$a->b->c}"'];
        yield 'a method call' => ['"{$a->name()}"'];
        yield 'a static property' => ['"{$a::$b}"'];
        yield 'followed by a letter' => ['"{$count}th"'];
        yield 'followed by a digit' => ['"{$v}1"'];
        yield 'followed by an underscore' => ['"{$a}_b"'];
        yield 'followed by a bracket' => ['"{$a}[0]"'];
        yield 'followed by an arrow' => ['"{$a}->b"'];
        yield 'a property followed by an arrow' => ['"{$a->b}->c"'];
        yield 'after a literal brace' => ['"{{$name}}"'];
        yield 'a single-quoted string' => ['\'{$name}\''];
        yield 'the deprecated form with an expression' => ['"${$name}"'];
    }

    public function testRemovesBracesThatChangeNothing(): void
    {
        foreach (self::fixed() as $case => [$code, $expected]) {
            $this->assertSame("<?php\n\$x = $expected;\n", $this->fix("<?php\n\$x = $code;\n"), $case);
        }
    }

    public function testKeepsBracesThatMatter(): void
    {
        foreach (self::kept() as $case => [$code]) {
            $this->assertSame("<?php\n\$x = $code;\n", $this->fix("<?php\n\$x = $code;\n"), $case);
        }
    }

    private function fix(string $code): string
    {
        Tokens::clearCache();
        $tokens = Tokens::fromCode($code);
        new NoUnneededStringBracesFixer()->fix(new SplFileInfo(__FILE__), $tokens);

        return $tokens->generateCode();
    }
}
