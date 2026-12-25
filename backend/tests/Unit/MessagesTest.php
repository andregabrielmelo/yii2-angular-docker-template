<?php

declare(strict_types=1);

namespace tests\Unit;

use Codeception\Test\Unit;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function dirname;

/**
 * Every message the code translates (Yii::t('app', ...) and Yii::t('app/error', ...)) has its
 * pt-BR translation, and no translation is left over.
 */
final class MessagesTest extends Unit
{
    private const array FILES = ['app' => 'app.php', 'app/error' => 'error.php'];

    public function testEveryMessageHasAPortugueseTranslation(): void
    {
        $used = $this->usedMessages();
        foreach (self::FILES as $category => $file) {
            /** @var array<string, string> $translations */
            $translations = require dirname(__DIR__, 2) . '/core/messages/pt-BR/' . $file;
            $keys = array_keys($translations);

            $this->assertSame([], array_values(array_diff($used[$category] ?? [], $keys)), "Missing in pt-BR/{$file}");
            $this->assertSame([], array_values(array_diff($keys, $used[$category] ?? [])), "Unused in pt-BR/{$file}");
            $this->assertNotContains('', $translations, "Empty translation in pt-BR/{$file}");
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function usedMessages(): array
    {
        $used = [];
        $root = dirname(__DIR__, 2);
        foreach (['commands', 'config', 'controllers', 'core', 'domain', 'mail', 'modules'] as $dir) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php' || str_contains($file->getPathname(), '/messages/')) {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                preg_match_all("/Yii::t\\('(app(?:\\/error)?)',\\s*'((?:[^'\\\\]|\\\\.)*)'/", $code, $matches, PREG_SET_ORDER);
                foreach ($matches as [, $category, $message]) {
                    $used[$category][] = stripslashes($message);
                }
            }
        }

        return array_map(static fn(array $messages): array => array_values(array_unique($messages)), $used);
    }
}
