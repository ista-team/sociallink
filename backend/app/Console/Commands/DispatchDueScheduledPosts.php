<?php

namespace App\Console\Commands;

use App\Jobs\DispatchToN8nJob;
use App\Models\ScheduledPost;
use Illuminate\Console\Command;

class DispatchDueScheduledPosts extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'posts:dispatch-due
                            {--dry-run : List due posts without dispatching them}';

    /**
     * The console command description.
     */
    protected $description = 'Dispatch all pending scheduled posts whose scheduled_at time has arrived to n8n.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $duePosts = ScheduledPost::where('status', 'pending')
            ->where('scheduled_at', '<=', now())
            ->with(['publication', 'socialAccount'])
            ->get();

        if ($duePosts->isEmpty()) {
            $this->info('No due posts to dispatch.');
            return self::SUCCESS;
        }

        $this->info("Found {$duePosts->count()} post(s) due for dispatch.");

        if ($this->option('dry-run')) {
            $this->table(
                ['ID', 'Workspace', 'Platform', 'Scheduled At'],
                $duePosts->map(fn ($p) => [
                    $p->id,
                    $p->workspace_id,
                    $p->socialAccount?->platform ?? 'N/A',
                    $p->scheduled_at->toDateTimeString(),
                ])
            );
            return self::SUCCESS;
        }

        foreach ($duePosts as $scheduledPost) {
            DispatchToN8nJob::dispatch($scheduledPost);

            $this->line(" → Dispatched job for ScheduledPost #{$scheduledPost->id}");
        }

        $this->info('All due posts have been queued.');

        return self::SUCCESS;
    }
}
