<?php
declare(strict_types=1);
namespace KramKit\Blog\Console\Command;

use KramKit\Blog\Model\Transfer\Archive;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ExportCommand extends Command
{
    private Archive $archive;
    public function __construct(Archive $archive) { $this->archive = $archive; parent::__construct(); }
    protected function configure(): void
    {
        $this->setName('kramkit:blog:export')->setDescription('Export blog content as JSON')
            ->addArgument('file', InputArgument::REQUIRED, 'New output file');
        parent::configure();
    }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $path = (string)$input->getArgument('file');
            if (str_contains($path, '://') || file_exists($path)) {
                throw new \RuntimeException('Choose a new local file for the archive.');
            }
            $json = json_encode($this->archive->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $mask = umask(0077);
            try {
                $file = fopen($path, 'xb');
            } finally {
                umask($mask);
            }
            if ($file === false) { throw new \RuntimeException('Cannot create output file.'); }
            try {
                $bytes = $json . "\n";
                if (fwrite($file, $bytes) !== strlen($bytes)) { throw new \RuntimeException('Could not write complete archive.'); }
            } catch (\Throwable $error) {
                unlink($path);
                throw $error;
            } finally {
                fclose($file);
            }
            $output->writeln('Blog archive exported.');
            return 0;
        } catch (\Throwable $e) { $output->writeln('<error>' . htmlspecialchars($e->getMessage(), ENT_QUOTES) . '</error>'); return 1; }
    }
}
