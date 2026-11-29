<?php

namespace Core\Security;

/**
 * Class Logger
 *
 * Writes to Server/Logs/{level}_log.txt
 *
 * @package Core\Security
 */
class Logger
{
    private string $log_dir;

    public function __construct()
    {
        $this->log_dir = __DIR__ . '/../../Logs';
    }

    public function logCritical(string $message, $context = []): void
    {
        $this->write('critical', $message, $context);
    }

    public function logError(string $message, $context = []): void
    {
        $this->write('error', $message, $context);
    }

    public function logWarning(string $message, $context = []): void
    {
        $this->write('warning', $message, $context);
    }

    public function logInfo(string $message, $context = []): void
    {
        $this->write('info', $message, $context);
    }

    public function logDebug(string $message, $context = []): void
    {
        $this->write('debug', $message, $context);
    }

    /**
     * Append a line to the level's log file
     *
     * @param string $level
     * @param string $message
     * @param mixed $context
     * @return void
     */
    private function write(string $level, string $message, $context = []): void
    {
        $line = '[' . date('Y-m-d H:i:s') . '] ' . strtoupper($level) . ': ' . $message;

        if (!empty($context)) {
            $line .= ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }

        @file_put_contents("$this->log_dir/{$level}_log.txt", $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
