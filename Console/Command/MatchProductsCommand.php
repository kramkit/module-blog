<?php
declare(strict_types=1);

namespace KramKit\Blog\Console\Command;

use KramKit\Blog\Model\{Database, Studio};
use KramKit\Blog\Model\Merchandising\Matches;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;

class MatchProductsCommand extends Command
{
    private const LOCK = 'kramkit_blog_product_matches';
    private const BATCH_SIZE = 50;

    public function __construct(
        private readonly Database $database,
        private readonly Studio $studio,
        private readonly Matches $matches,
        private readonly LockManagerInterface $locks,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:blog:match-products')->setDescription('Refresh automatic product matches for blog articles')
            ->addOption('post-id', null, InputOption::VALUE_REQUIRED, 'Refresh a single article by ID');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $option = $input->getOption('post-id');
        if ($option !== null && (!ctype_digit((string)$option) || (int)$option < 1)) {
            $output->writeln('<error>Provide a positive article ID.</error>');
            return Command::INVALID;
        }
        if (!$this->locks->lock(self::LOCK, 0)) {
            $output->writeln('<error>A product match refresh is already running.</error>');
            return Command::FAILURE;
        }
        $refreshed = $changed = $failed = 0;
        try {
            $db = $this->database->db();
            $end = (int)$db->fetchOne($this->database->select('post', ['last' => new \Zend_Db_Expr('MAX(post.id)')]));
            $last = 0;
            do {
                $select = $this->database->select('post', 'id')->where('id > ?', $last)
                    ->where('id <= ?', $end)->order('id ASC')->limit(self::BATCH_SIZE);
                if ($option !== null) {
                    $select->where('id = ?', (int)$option);
                }
                $batch = $db->fetchCol($select);
                foreach ($batch as $id) {
                    $last = (int)$id;
                    try {
                        if ($this->refresh($last)) {
                            $refreshed++;
                        } else {
                            $changed++;
                        }
                    } catch (\Exception $error) {
                        $failed++;
                        $this->logger->error('Blog product match refresh failed.', ['post_id' => $last, 'exception' => $error]);
                        $output->writeln("<error>Could not refresh article $last. Check the application log.</error>");
                    }
                }
            } while (count($batch) === self::BATCH_SIZE);
        } finally {
            $this->locks->unlock(self::LOCK);
        }
        if ($option !== null && !$refreshed && !$changed && !$failed) {
            $output->writeln('<error>The article does not exist.</error>');
            return Command::FAILURE;
        }
        $output->writeln("Refreshed $refreshed article(s). Changed or removed during refresh: $changed. Failed: $failed.");
        return $failed || $changed ? Command::FAILURE : Command::SUCCESS;
    }

    private function refresh(int $id): bool
    {
        $article = $this->studio->post($id);
        if (!$article) {
            return false;
        }
        $ranked = $this->matches->prepare($article);
        return $this->database->transaction(function () use ($id, $article, $ranked): bool {
            $select = $this->database->select('post', 'version')->where('id = ?', $id)->forUpdate();
            $version = $this->database->db()->fetchOne($select);
            if ((int)$version !== $article['version']) {
                return false;
            }
            $this->matches->replace($id, $ranked);
            return true;
        });
    }
}
