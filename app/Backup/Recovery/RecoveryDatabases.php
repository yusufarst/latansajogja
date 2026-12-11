<?php

namespace App\Backup\Recovery;

use App\Backup\Database;
use App\Backup\Refusal;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * The fixed database operations of a recovery (docs/10 §9), run as the recovery login against the maintenance database:
 * create the isolated copy, end sessions, rename, and drop only the recovery's own scratch database. No free SQL: every
 * statement is built here from a validated recovery id and the live database's own name.
 */
final class RecoveryDatabases
{
    /** The name of the live database (the default connection's). */
    public static function live(): string
    {
        return (string) config('database.connections.'.config('database.default').'.database');
    }

    public static function restoreName(string $id): string
    {
        self::assertId($id);

        return self::live().'_restore_'.$id;
    }

    public static function preRestoreName(string $id): string
    {
        self::assertId($id);

        return self::live().'_pre_restore_'.$id;
    }

    public function exists(string $name): bool
    {
        return $this->db()->selectOne('select 1 as found from pg_database where datname = ?', [$name]) !== null;
    }

    public function oid(string $name): ?int
    {
        $row = $this->db()->selectOne('select oid::int as oid from pg_database where datname = ?', [$name]);

        return $row === null ? null : (int) $row->oid;
    }

    public function size(string $name): int
    {
        return (int) $this->db()->scalar('select pg_database_size(?)', [$name]);
    }

    /** Creates the isolated database with the live database's encoding and locale; `$owner` is the owner role in production. */
    public function createLike(string $id, ?string $owner): void
    {
        $name = self::restoreName($id);
        $live = $this->db()->selectOne('select pg_encoding_to_char(encoding) as encoding, datcollate, datctype, datlocprovider, to_jsonb(d) as raw
            from pg_database d where datname = ?', [self::live()]);
        if ($live === null) {
            throw new Refusal('RESTORE_FAILED', [], 'The live database is not found.');
        }
        $raw = json_decode((string) $live->raw, true);
        $locale = (string) ($raw['datlocale'] ?? $raw['daticulocale'] ?? '');
        $sql = 'create database '.self::quote($name).' template template0 encoding '.$this->literal((string) $live->encoding);
        $sql .= match ((string) $live->datlocprovider) {
            'i' => ' locale_provider icu icu_locale '.$this->literal($locale).' lc_collate '.$this->literal((string) $live->datcollate).' lc_ctype '.$this->literal((string) $live->datctype),
            'b' => ' locale_provider builtin locale '.$this->literal($locale),
            default => ' lc_collate '.$this->literal((string) $live->datcollate).' lc_ctype '.$this->literal((string) $live->datctype),
        };
        if ($owner !== null && $owner !== '') {
            $sql .= ' owner '.self::quote($owner);
        }
        $this->db()->unprepared($sql);
    }

    /** The database comment, which carries the production mark of docs/10 §3. */
    public function comment(string $name): ?string
    {
        $value = $this->db()->scalar("select shobj_description(oid, 'pg_database') from pg_database where datname = ?", [$name]);

        return is_string($value) ? $value : null;
    }

    public function setComment(string $name, ?string $comment): void
    {
        $this->db()->unprepared('comment on database '.self::quote($name).' is '.($comment === null ? 'null' : $this->literal($comment)));
    }

    public function allowConnections(string $name, bool $allow): void
    {
        $this->db()->unprepared('alter database '.self::quote($name).' with allow_connections '.($allow ? 'true' : 'false'));
    }

    /**
     * Who of PUBLIC and the application's login holds CONNECT on `$name` (directly or by the default privileges): the
     * grants the write fence takes away and gives back. `PUBLIC` or a role name.
     *
     * @return list<string>
     */
    public function fenceHolders(string $name): array
    {
        $login = (string) config('database.connections.'.config('database.default').'.username');
        $rows = $this->db()->select("select distinct case when a.grantee = 0 then 'PUBLIC' else r.rolname end as holder
            from pg_database d cross join lateral aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) a
            left join pg_roles r on r.oid = a.grantee
            where d.datname = ? and a.privilege_type = 'CONNECT'", [$name]);

        return array_values(array_filter(array_map(fn ($row) => (string) $row->holder, $rows), fn (string $h) => $h === 'PUBLIC' || $h === $login));
    }

    /**
     * The write fence of the drain (docs/10 §9): takes CONNECT on `$name` from `$holders`, then ends every session on it but
     * this one and `$ownPid`, so no session that was idle at the drain, and no new one, can write to the live database
     * after it. A superuser login (development only) is not held back by the revoke; production logins never are superusers.
     *
     * @param  list<string>  $holders
     */
    public function fence(string $name, array $holders, int $ownPid): void
    {
        foreach ($holders as $holder) {
            $this->db()->unprepared('revoke connect on database '.self::quote($name).' from '.($holder === 'PUBLIC' ? 'public' : self::quote($holder)));
        }
        $this->db()->select('select pg_terminate_backend(pid) from pg_stat_activity where datname = ? and pid <> pg_backend_pid() and pid <> ?', [$name, $ownPid]);
    }

    /** Gives back the CONNECT the fence took. @param list<string> $holders */
    public function unfence(string $name, array $holders): void
    {
        foreach ($holders as $holder) {
            $this->db()->unprepared('grant connect on database '.self::quote($name).' to '.($holder === 'PUBLIC' ? 'public' : self::quote($holder)));
        }
    }

    /** Gives `$role` the right to connect to `$database` and takes it from everyone else, when the role exists (docs/10 §2). */
    public function grantConnect(string $database, string $role): void
    {
        if ($this->db()->selectOne('select 1 as found from pg_roles where rolname = ?', [$role]) === null) {
            return;
        }
        $this->db()->unprepared('revoke all on database '.self::quote($database).' from public');
        $this->db()->unprepared('grant connect on database '.self::quote($database).' to '.self::quote($role));
    }

    /** Ends every session on `$name` except this one. Returns how many it signalled. */
    public function terminate(string $name): int
    {
        $rows = $this->db()->select('select pg_terminate_backend(pid) as ended from pg_stat_activity where datname = ? and pid <> pg_backend_pid()', [$name]);

        return count($rows);
    }

    public function rename(string $from, string $to): void
    {
        $this->db()->unprepared('alter database '.self::quote($from).' rename to '.self::quote($to));
    }

    /** Drops the recovery's own scratch database, and nothing else: the name is rebuilt from the id, never taken as given. */
    public function dropScratch(string $id): void
    {
        $name = self::restoreName($id);
        if (! $this->exists($name)) {
            return;
        }
        $this->terminate($name);
        $this->db()->unprepared('drop database if exists '.self::quote($name));
    }

    /**
     * Runtime sessions (the application's login) on the live database that are doing work, not counting `$ownPid`: the
     * session of the process that runs the recovery, which holds its lock and must never be ended by it.
     */
    public function busyRuntimeSessions(string $name, int $ownPid): int
    {
        $login = (string) config('database.connections.'.config('database.default').'.username');

        return (int) $this->db()->scalar("select count(*) from pg_stat_activity where datname = ? and usename = ?
            and pid <> pg_backend_pid() and pid <> ? and state in ('active', 'idle in transaction', 'idle in transaction (aborted)')", [$name, $login, $ownPid]);
    }

    /** Ends the runtime sessions on the live database but `$ownPid`: an open transaction rolls back, so no write is half done. */
    public function terminateRuntimeSessions(string $name, int $ownPid): int
    {
        $login = (string) config('database.connections.'.config('database.default').'.username');

        return count($this->db()->select('select pg_terminate_backend(pid) from pg_stat_activity where datname = ? and usename = ? and pid <> pg_backend_pid() and pid <> ?', [$name, $login, $ownPid]));
    }

    /** The connection to the maintenance database. */
    private function db(): Connection
    {
        return Database::connection('recovery');
    }

    private function literal(string $value): string
    {
        return $this->db()->getPdo()->quote($value);
    }

    public static function quote(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }

    private static function assertId(string $id): void
    {
        if (! RecoveryControl::isValidId($id)) {
            throw new InvalidArgumentException('Not a recovery id.');
        }
    }

    /** A connection to another database of the same server with the recovery login (validation of the isolated copy). */
    public static function connectionTo(string $database, string $as = 'restore_check'): Connection
    {
        $config = Database::config('recovery');
        config(["database.connections.{$as}" => [...$config, 'database' => $database]]);
        DB::purge($as);

        try {
            return DB::connection($as);
        } catch (Throwable $e) {
            throw new Refusal('VALIDATION_FAILED', ['alasan' => 'tidak bisa terhubung'], $e->getMessage());
        }
    }
}
