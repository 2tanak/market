<?php

namespace Modules\Chat\Console;

use Illuminate\Console\Command;
use Modules\Chat\Services\ChatTrace;

class ClearChatTraceLogCommand extends Command
{
    protected $signature = 'chat:trace-clear';

    protected $description = 'Очистить лог-файл пошаговой трассировки чата (storage/logs/chat_trace.log)';

    public function handle(): int
    {
        $path = ChatTrace::clearLog();
        $this->info("Лог трассировки чата очищен: {$path}");

        return self::SUCCESS;
    }
}
