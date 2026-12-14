<?php

namespace App\Domains;

final class ProcessDnsTxtResolver implements DomainTxtResolver
{
    /** @return array{status:string,records:list<string>} */
    public function resolve(string $hostname): array
    {
        DomainRequests::hostname($hostname);
        if (! function_exists('proc_open')) {
            return ['status' => 'resolver_unavailable', 'records' => []];
        }
        // Constant PHP code, no shell, no URLs or executable path selected by the request.
        $script = <<<'PHP'
$in=json_decode((string)fgets(STDIN,1024),true);if(!is_array($in)||!is_string($in['hostname']??null)||strlen($in['hostname'])>253||!preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D',$in['hostname']))exit(2);$rows=dns_get_record('_kampilo.'.$in['hostname'],DNS_TXT);if(!is_array($rows)||count($rows)>50)exit(2);$out=[];foreach($rows as$row){$text=$row['txt']??null;if(!is_string($text)||strlen($text)>4096)exit(2);$out[]=$text;}$json=json_encode(['status'=>'ok','records'=>$out]);if(!is_string($json)||strlen($json)>16384)exit(2);echo $json;
PHP;

        return $this->runChild($hostname, $script);
    }

    /** @return array{status:string,records:list<string>} */
    private function runChild(string $hostname, string $script): array
    {
        // Windows anonymous PHP pipes cannot enforce the POSIX nonblocking deadline.
        if (PHP_OS_FAMILY === 'Windows') {
            return ['status' => 'resolver_unavailable', 'records' => []];
        }
        $pipes = [];
        $process = @proc_open([PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', '-r', $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (! is_resource($process)) {
            return ['status' => 'resolver_unavailable', 'records' => []];
        }
        $output = '';
        $exit = -1;
        $started = microtime(true);
        $failure = null;
        try {
            fwrite($pipes[0], json_encode(['hostname' => $hostname], JSON_THROW_ON_ERROR)."\n");
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            while (true) {
                $output .= (string) stream_get_contents($pipes[1]);
                stream_get_contents($pipes[2]);
                if (strlen($output) > 16384) {
                    $failure = 'response_limit';
                    break;
                }if (microtime(true) - $started >= 3) {
                    $failure = 'dns_timeout';
                    break;
                }$state = proc_get_status($process);
                if (! $state['running']) {
                    $exit = $state['exitcode'];
                    break;
                }usleep(10000);
            }
            $output .= (string) stream_get_contents($pipes[1]);
        } finally {
            $state = proc_get_status($process);
            if ($state['running']) {
                proc_terminate($process, 9);
            }fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }
        if ($failure !== null || $exit !== 0 || strlen($output) > 16384) {
            return ['status' => $failure ?? 'dns_unavailable', 'records' => []];
        }
        $data = json_decode($output, true, 4);
        if (! is_array($data) || ($data['status'] ?? null) !== 'ok' || ! is_array($data['records'] ?? null) || ! array_is_list($data['records']) || count($data['records']) > 50) {
            return ['status' => 'dns_unavailable', 'records' => []];
        }
        foreach ($data['records'] as $value) {
            if (! is_string($value) || strlen($value) > 4096) {
                return ['status' => 'dns_unavailable', 'records' => []];
            }
        }

        return ['status' => 'ok', 'records' => $data['records']];
    }
}
