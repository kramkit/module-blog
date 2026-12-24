<?php
declare(strict_types=1);

namespace KramKit\Blog\Console\Command;

use KramKit\Blog\Model\Transfer\{Archive, Mapping, Source};
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;

class ImportCommand extends Command
{
    public function __construct(
        private readonly Archive $archive,
        private readonly Source $source,
        private readonly Mapping $mapping,
        private readonly StoreManagerInterface $stores
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:blog:import')
            ->setDescription('Preview or import local article files or a database staging batch')
            ->addArgument('file', InputArgument::OPTIONAL, 'Local import file')
            ->addOption('batch', null, InputOption::VALUE_REQUIRED, 'Read kramkit_blog_import_<batch> from the local database')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Save new records')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Destination store-view code or ID for all new records')
            ->addOption('column', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Map CSV header to a supported field')
            ->addOption('delimiter', null, InputOption::VALUE_REQUIRED, 'CSV delimiter: comma, semicolon or tab', 'comma')
            ->addOption('url-map', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Rewrite links and canonical URLs from one directory prefix to another')
            ->addOption('media-map', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Rewrite image URLs from one directory prefix to another');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $delimiter = match ($input->getOption('delimiter')) {
                'comma' => ',', 'semicolon' => ';', 'tab' => "\t",
                default => throw new \InvalidArgumentException('Select comma, semicolon or tab as the CSV delimiter.')
            };
            $batch = $input->getOption('batch');
            $file = $input->getArgument('file');
            if (($batch === null) === ($file === null)) {
                throw new \InvalidArgumentException('Choose one local file or a database batch.');
            }
            if ($batch !== null && ($delimiter !== ',' || $input->getOption('column'))) {
                throw new \InvalidArgumentException('Map staging column names in the database view.');
            }
            $data = $batch !== null
                ? $this->source->staged($this->archive->stagingRows((string)$batch))
                : $this->source->read((string)$file, $this->mapping->pairs($input->getOption('column')), $delimiter);
            $store = $input->getOption('store');
            $storeId = $store === null ? null : (int)$this->stores->getStore(ctype_digit($store) ? (int)$store : $store)->getId();
            $data = $this->mapping->rewrite($data, $this->mapping->pairs($input->getOption('url-map')),
                $this->mapping->pairs($input->getOption('media-map')), $storeId);
            $result = $this->archive->import($data, (bool)$input->getOption('apply'));
            $output->writeln(sprintf('%s | New terms %d | New articles %d | Existing terms %d | Existing articles %d',
                $result['applied'] ? 'Imported' : 'Preview', $result['terms_new'], $result['posts_new'],
                $result['terms_existing'], $result['posts_existing']));
            return Command::SUCCESS;
        } catch (\Exception $error) {
            $output->writeln('<error>' . OutputFormatter::escape($error->getMessage()) . '</error>');
            return Command::FAILURE;
        }
    }
}
