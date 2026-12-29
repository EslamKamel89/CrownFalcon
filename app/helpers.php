<?php

use Illuminate\Support\Facades\Log;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

if (! function_exists('pr')) {
    /**
     * Log a readable value to laravel.log with its runtime type and call site, then return it unchanged.
     *
     * @template T
     *
     * @param  T  $value
     * @param  string|null  $t  Optional log label.
     * @return T The original value.
     */
    function pr(mixed $value, ?string $t = null): mixed
    {
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
        $title = $t ?? 'Debug value';
        $type = get_debug_type($value);
        $source = ($caller['file'] ?? 'unknown').':'.($caller['line'] ?? '?');

        $dumper = new CliDumper;
        $dumper->setColors(false);
        $data = (new VarCloner)->cloneVar($value);
        $output = $dumper->dump($data, true);
        $lines = rtrim($output ?? '', "\r\n");
        $indented = '    '.str_replace("\n", "\n    ", $lines);
        $divider = str_repeat('─', 60);

        $message = implode("\n", [
            '',
            $divider,
            "[pr] $title",
            $divider,
            "Type:   $type",
            "Source: $source",
            '',
            'Value:',
            $indented,
            $divider,
        ]);
        Log::channel('single')->info($message);

        return $value;
    }
}

if (! function_exists('prd')) {
    /**
     * Dump a readable value to the console with its runtime type and call site, then return it unchanged.
     *
     * @template T
     *
     * @param  T  $value
     * @param  string|null  $t  Optional console label.
     * @return T The original value.
     */
    function prd(mixed $value, ?string $t = null): mixed
    {
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];

        $details = [
            'Label' => $t ?? 'Debug value',
            'Type' => get_debug_type($value),
            'Source' => ($caller['file'] ?? 'unknown').':'.($caller['line'] ?? '?'),
            'Value' => $value,
        ];
        $data = (new VarCloner)->cloneVar($details);
        (new CliDumper)->dump($data);

        return $value;
    }
}
