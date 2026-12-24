<?php
declare(strict_types=1);

use KramKit\Blog\Console\Command\ImportCommand;
use KramKit\Blog\Model\{Database, Studio};
use Magento\Framework\App\{Bootstrap, State};
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Tester\CommandTester;

if (PHP_SAPI !== 'cli' || !in_array('--local', $argv, true) || !is_file(getcwd() . '/app/bootstrap.php')) {
    exit("Run from the root of a local development store with --local.\n");
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$state = $om->get(State::class);
if ($state->getMode() !== State::MODE_DEVELOPER) {
    throw new RuntimeException('Run this test only on a development store.');
}
$state->setAreaCode('adminhtml');
$manager = $om->get(StoreManagerInterface::class);
$store = (int)array_key_first($manager->getStores());
$sql = $om->get(Database::class);
$studio = $om->get(Studio::class);
$command = new CommandTester($om->get(ImportCommand::class));
$db = $sql->db();
$batch = 'guides' . bin2hex(random_bytes(5));
$table = $sql->table('import_' . $batch);
$quoted = $db->quoteIdentifier($table);
$test = static function (array $input, int $status, string $contains) use ($command): void {
    if ($command->execute($input) !== $status || !str_contains($command->getDisplay(), $contains)) {
        throw new RuntimeException('Unexpected import result. ' . $command->getDisplay());
    }
};
$db->query("CREATE TEMPORARY TABLE $quoted (source_id INT, title VARCHAR(120), slug VARCHAR(120), body TEXT,
    status VARCHAR(32), tags VARCHAR(120)) DEFAULT CHARSET=utf8mb4");
try {
    $db->beginTransaction();
    $row = ['source_id' => 1, 'title' => 'An afternoon in Zürich', 'slug' => $batch,
        'body' => '<p>Notes from the lake.</p>', 'status' => 'published', 'tags' => "$batch-lake|$batch-park"];
    $db->insert($table, $row);
    $input = ['--batch' => $batch, '--store' => (string)$store];
    $test(['--batch' => 'invalid.batch'], 1, 'batch name');
    $test($input + ['file' => 'sample.csv'], 1, 'Choose one');
    $test($input, 0, 'Preview | New terms 2 | New articles 1');
    if ($studio->bySlug($batch)) {
        throw new RuntimeException('Preview wrote to the blog.');
    }
    $test($input + ['--apply' => true], 0, 'Imported | New terms 2 | New articles 1');
    $post = $studio->bySlug($batch);
    if ($post['status'] !== 'draft' || $post['store_ids'] !== [$store] || count($post['tags']) !== 2
        || $post['title'] !== $row['title']
    ) {
        throw new RuntimeException('Staging did not preserve the mapped article.');
    }
    $test($input + ['--apply' => true], 0, 'New articles 0');
    $db->insert($table, $row);
    $test($input, 1, 'unique, nonempty source IDs');
    if ((int)$db->fetchOne("SELECT COUNT(*) FROM $quoted WHERE status = 'published'") !== 2) {
        throw new RuntimeException('Source data changed.');
    }
} finally {
    $db->rollBack();
    $db->query("DROP TEMPORARY TABLE $quoted");
}
if ($studio->bySlug($batch)) {
    throw new RuntimeException('The staging test left an article behind.');
}
echo "Verified staging input, preview, scoped drafts, repeat import and source isolation.\n";
