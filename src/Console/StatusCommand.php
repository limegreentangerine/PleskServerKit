<?php

namespace PleskServerKit\Console;

use Throwable;
use RuntimeException;

/**
 * Shows or sets the Plesk status (active, suspended or disabled) of an instance's domain.
 */
class StatusCommand extends PleskCommand
{
    private const STATUSES = ['active', 'suspended', 'disabled'];

    protected $signature = 'plesk:status
        {environment : staging or production}
        {status? : active, suspended or disabled (omit to show the current status)}
        {--server= : A server name from PLESK_SERVERS, when the domain is on more than one}
        {--yes : Suspend or disable without asking}';

    protected $description = "Show or set the Plesk status of this site's staging or production instance.";

    public function handle(): int
    {
        try {
            $environment = $this->environment();
            $status = $this->input->getArgument('status');
            if ($status !== null && !in_array($status, self::STATUSES, true)) {
                throw new RuntimeException('The status must be active, suspended or disabled.');
            }

            [$server, $plesk, $domain, $existing] = $this->findInstance($environment);
            $current = $plesk->domainStatus((int) $existing['id'])['status'];

            if ($status === null) {
                $this->output->writeln("{$domain} on {$server} is {$current}.");

                return static::SUCCESS;
            }
            if ($status === $current) {
                $this->output->writeln("{$domain} is already {$status}.");

                return static::SUCCESS;
            }
            if ($status !== 'active' && !$this->input->getOption('yes') && !$this->output->confirm("Set {$domain} on {$server} to {$status}? Its sites stop being served.", false)) {
                throw new RuntimeException("Not confirmed, {$domain} is still {$current}.");
            }

            $plesk->setDomainStatus((int) $existing['id'], $status);
            $this->output->success("{$domain} is now {$status} (was {$current}).");
        } catch (Throwable $e) {
            $this->output->error($e->getMessage());

            return static::FAILURE;
        }

        return static::SUCCESS;
    }
}
