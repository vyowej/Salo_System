<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

trait RunsTwoConnectionLockRace
{
    /**
     * Spawn two independent PHP CLI processes / MariaDB connections, prove Connection B
     * enters InnoDB LOCK WAIT behind Connection A (via INNODB_TRX/INNODB_LOCK_WAITS or
     * authoritative SHOW ENGINE INNODB STATUS transaction lock-wait state), release A,
     * and return [stdoutA, stdoutB].
     *
     * @param  list<string>  $argsA
     * @param  list<string>  $argsB
     * @return array{string, string}
     */
    private function runTwoConnectionLockRace(string $bodyA, array $argsA, string $bodyB, array $argsB): array
    {
        $uid = uniqid('r4_race_', true);
        $acqFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_acq.json';
        $relFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_rel.flag';
        $bStartFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_bstart.json';
        $scriptA = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_a.php';
        $scriptB = sys_get_temp_dir().DIRECTORY_SEPARATOR.$uid.'_b.php';

        $bootstrap = <<<'PHP'
require getcwd() . '/vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_DATABASE=salo_test');
putenv('CACHE_STORE=file');
$app = require getcwd() . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'file']);
$dbName = \Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db;
if ($dbName !== 'salo_test') {
    fwrite(STDERR, 'Wrong DB: ' . $dbName);
    exit(2);
}
$cid = (int) \Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS cid')->cid;
PHP;

        file_put_contents($scriptA, "<?php\n".$bootstrap."\n".$bodyA."\n");
        file_put_contents($scriptB, "<?php\n".$bootstrap."\n".$bodyB."\n");

        $env = ['APP_ENV' => 'testing', 'DB_DATABASE' => 'salo_test', 'CACHE_STORE' => 'file'];
        $procA = new Process(array_merge([PHP_BINARY, $scriptA, $acqFile, $relFile], $argsA), base_path(), $env);
        $procB = new Process(array_merge([PHP_BINARY, $scriptB, $bStartFile], $argsB), base_path(), $env);

        try {
            $t0 = microtime(true);
            $procA->start();
            $dlA = microtime(true) + 12.0;
            while (! file_exists($acqFile) && $procA->isRunning() && microtime(true) < $dlA) {
                usleep(20000);
            }
            $tA = microtime(true);
            $this->assertFileExists(
                $acqFile,
                'Connection A did not acquire lock in time. stderr='.$procA->getErrorOutput().' stdout='.$procA->getOutput()
            );
            $threadA = (int) (json_decode((string) file_get_contents($acqFile), true)['mysql_thread_id'] ?? 0);
            $parentCid = (int) DB::selectOne('SELECT CONNECTION_ID() AS cid')->cid;
            $this->assertNotSame($parentCid, $threadA);

            $procB->start();
            $dlB = microtime(true) + 12.0;
            while (! file_exists($bStartFile) && $procB->isRunning() && microtime(true) < $dlB) {
                usleep(20000);
            }
            $tB = microtime(true);
            $this->assertFileExists(
                $bStartFile,
                'Connection B did not start in time. stderr='.$procB->getErrorOutput().' stdout='.$procB->getOutput()
            );
            $threadB = (int) (json_decode((string) file_get_contents($bStartFile), true)['mysql_thread_id'] ?? 0);
            $this->assertNotSame($threadA, $threadB);

            $sawLockWait = false;
            $wDl = microtime(true) + 12.0;
            while (microtime(true) < $wDl) {
                if (! $procB->isRunning()) {
                    break;
                }

                if ($this->isThreadWaitingOnConnectionLock($threadA, $threadB)) {
                    $sawLockWait = true;
                    break;
                }

                usleep(20000);
            }
            $tW = microtime(true);

            if (! $sawLockWait) {
                $allTrx = json_encode(DB::select('SELECT trx_id, trx_state, trx_mysql_thread_id, trx_query FROM INFORMATION_SCHEMA.INNODB_TRX'));
                $lockWaits = json_encode(DB::select('SELECT requesting_trx_id, requested_lock_id, blocking_trx_id, blocking_lock_id FROM INFORMATION_SCHEMA.INNODB_LOCK_WAITS'));
                $procList = json_encode(DB::select('SELECT ID, COMMAND, TIME, STATE, INFO FROM INFORMATION_SCHEMA.PROCESSLIST WHERE ID IN (?, ?)', [$threadA, $threadB]));
                $rawStatus = (string) (DB::selectOne('SHOW ENGINE INNODB STATUS')->Status ?? '');
                $txPos = strpos($rawStatus, 'TRANSACTIONS');
                $txSnippet = $txPos !== false ? substr($rawStatus, $txPos, 1500) : substr($rawStatus, 0, 1500);
                $this->fail(
                    'Expected Connection B to enter InnoDB LOCK WAIT behind Connection A. '
                    .'timings='.round($tA - $t0, 2).'/'.round($tB - $tA, 2).'/'.round($tW - $tB, 2)
                    .' threadA='.$threadA.' threadB='.$threadB
                    .' allTrx='.$allTrx
                    .' lockWaits='.$lockWaits
                    .' procList='.$procList
                    .' innodbTx='.$txSnippet
                    .' ProcB running='.($procB->isRunning() ? 'true' : 'false')
                    .' exit='.$procB->getExitCode()
                    .' stderr='.$procB->getErrorOutput()
                    .' stdout='.$procB->getOutput()
                );
            }

            file_put_contents($relFile, '1');
            $procA->wait();
            $procB->wait();

            $this->assertSame(0, $procA->getExitCode(), 'Connection A failed: '.$procA->getErrorOutput().' '.$procA->getOutput());
            $this->assertSame(0, $procB->getExitCode(), 'Connection B failed: '.$procB->getErrorOutput().' '.$procB->getOutput());

            return [$procA->getOutput(), $procB->getOutput()];
        } finally {
            if ($procA->isRunning()) {
                @file_put_contents($relFile, '1');
                $procA->stop(1);
            }
            if ($procB->isRunning()) {
                $procB->stop(1);
            }
            @unlink($acqFile);
            @unlink($relFile);
            @unlink($bStartFile);
            @unlink($scriptA);
            @unlink($scriptB);
        }
    }

    private function isThreadWaitingOnConnectionLock(int $threadA, int $threadB): bool
    {
        $trx = DB::selectOne(
            'SELECT req.trx_state, blk.trx_mysql_thread_id AS blocking_thread_id
             FROM INFORMATION_SCHEMA.INNODB_TRX req
             LEFT JOIN INFORMATION_SCHEMA.INNODB_LOCK_WAITS w ON w.requesting_trx_id = req.trx_id
             LEFT JOIN INFORMATION_SCHEMA.INNODB_TRX blk ON blk.trx_id = w.blocking_trx_id
             WHERE req.trx_mysql_thread_id = ?',
            [$threadB]
        );

        if (
            $trx
            && $trx->trx_state === 'LOCK WAIT'
            && ($trx->blocking_thread_id === null || (int) $trx->blocking_thread_id === $threadA)
        ) {
            return true;
        }

        // MariaDB 10.11 can keep INNODB_TRX as RUNNING / omit INNODB_LOCK_WAITS when a const-table
        // SELECT ... FOR UPDATE blocks during Statistics/index_read; SHOW ENGINE INNODB STATUS
        // directly reflects InnoDB's live trx_sys lock-wait state.
        $rawStatus = (string) (DB::selectOne('SHOW ENGINE INNODB STATUS')->Status ?? '');
        if ($rawStatus === '') {
            return false;
        }

        $ownerActive = DB::table('INFORMATION_SCHEMA.INNODB_TRX')
            ->where('trx_mysql_thread_id', $threadA)
            ->exists();
        if (! $ownerActive) {
            return false;
        }

        $blocks = preg_split('/---TRANSACTION\s+/', $rawStatus) ?: [];
        foreach ($blocks as $block) {
            if (
                preg_match('/\bMariaDB thread id\s+'.$threadB.'\b/', $block) === 1
                && str_contains($block, 'LOCK WAIT')
                && (str_contains($block, 'TRX HAS BEEN WAITING') || str_contains($block, 'waiting'))
            ) {
                return true;
            }
        }

        return false;
    }
}
