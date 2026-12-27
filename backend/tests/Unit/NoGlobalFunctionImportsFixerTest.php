<?php

declare(strict_types=1);

namespace tests\Unit;

use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;
use tests\Support\TestCase;
use tools\CodeStyle\NoGlobalFunctionImportsFixer;

final class NoGlobalFunctionImportsFixerTest extends TestCase
{
    private const string HEAD = "<?php\nnamespace App;\n\nuse Foo\\Bar;\n";

    public function testRemovesGlobalImports(): void
    {
        $cases = [
            'a function' => "use function strlen;\n",
            'a constant' => "use const PHP_EOL;\n",
            'a leading backslash' => "use function \\strlen;\n",
            'a list' => "use function count, strlen;\n",
            'several' => "use function count;\nuse function strlen;\n\nuse const PHP_EOL;\n",
        ];
        foreach ($cases as $case => $imports) {
            $code = self::HEAD . "\n" . $imports . "\nstrlen(PHP_EOL);\n";
            $this->assertStringNotContainsString('use function', $this->fix($code), $case);
            $this->assertStringNotContainsString('use const', $this->fix($code), $case);
            $this->assertStringContainsString("use Foo\\Bar;\n", $this->fix($code), $case);
            $this->assertStringContainsString("\nstrlen(PHP_EOL);\n", $this->fix($code), $case);
        }
    }

    public function testKeepsOtherImports(): void
    {
        $cases = [
            'a namespaced function' => "use function Foo\\bar;\n",
            'an alias' => "use function strlen as len;\n",
            'a group' => "use function Foo\\{bar, baz};\n",
            'a class' => "use Foo\\Baz;\n",
            'a closure' => "\$f = function () use (\$a) {};\n",
        ];
        foreach ($cases as $case => $code) {
            $code = self::HEAD . "\n" . $code;
            $this->assertSame($code, $this->fix($code), $case);
        }
    }

    public function testKeepsTraitUses(): void
    {
        $code = self::HEAD . "\nfinal class A\n{\n    use Bar;\n}\n";
        $this->assertSame($code, $this->fix($code));
    }

    private function fix(string $code): string
    {
        Tokens::clearCache();
        $tokens = Tokens::fromCode($code);
        new NoGlobalFunctionImportsFixer()->fix(new SplFileInfo(__FILE__), $tokens);

        return $tokens->generateCode();
    }
}
