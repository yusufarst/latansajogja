-- Database identities of Latansa Jogja (docs/10-DATA-PROTECTION.md §2).
--
-- Run by the operator as the database superuser, connected to the application database, after it exists and before
-- the first migration. Idempotent: running it again re-applies the grants. It holds no password: set each login's
-- password afterwards with \password <role> in psql, typed in the terminal and stored only in Coolify.
-- Tested in CI (T-DP-02). Never run by a coding agent against production.

do $$
begin
    if not exists (select 1 from pg_roles where rolname = 'latansajogja_owner') then
        create role latansajogja_owner nologin;
    end if;
    if not exists (select 1 from pg_roles where rolname = 'latansajogja_migrator') then
        create role latansajogja_migrator login;
    end if;
    if not exists (select 1 from pg_roles where rolname = 'latansajogja_app') then
        create role latansajogja_app login;
    end if;
    if not exists (select 1 from pg_roles where rolname = 'latansajogja_backup') then
        create role latansajogja_backup login;
    end if;
    if not exists (select 1 from pg_roles where rolname = 'latansajogja_recovery') then
        create role latansajogja_recovery login;
    end if;
end
$$;

-- Attributes are set every time, so a drifted role is corrected.
alter role latansajogja_owner nologin nosuperuser nocreatedb nocreaterole noreplication nobypassrls;
alter role latansajogja_migrator login nosuperuser nocreatedb nocreaterole noreplication nobypassrls;
alter role latansajogja_app login nosuperuser nocreatedb nocreaterole noreplication nobypassrls;
alter role latansajogja_backup login nosuperuser nocreatedb nocreaterole noreplication nobypassrls;
alter role latansajogja_recovery login nosuperuser createdb nocreaterole noreplication nobypassrls;

-- The migrator and the recovery service act as the owner, so every object they create belongs to the owner.
grant latansajogja_owner to latansajogja_migrator;
grant latansajogja_owner to latansajogja_recovery;
alter role latansajogja_migrator set role = 'latansajogja_owner';
grant pg_read_all_data to latansajogja_backup;
grant pg_signal_backend to latansajogja_recovery;

do $$
declare
    db text := current_database();
begin
    execute format('alter database %I owner to latansajogja_owner', db);
    execute format('revoke all on database %I from public', db);
    execute format('grant connect on database %I to latansajogja_migrator, latansajogja_app, latansajogja_backup, latansajogja_recovery', db);
end
$$;

alter schema public owner to latansajogja_owner;
revoke create on schema public from public;
grant usage on schema public to latansajogja_app, latansajogja_backup;

-- Existing objects (a database migrated before this script ran) move to the owner.
do $$
declare
    r record;
begin
    for r in select c.oid::regclass as name from pg_class c join pg_namespace n on n.oid = c.relnamespace
             where n.nspname = 'public' and (c.relkind in ('r', 'p', 'v', 'm')
                or (c.relkind = 'S' and not exists (select 1 from pg_depend d where d.objid = c.oid and d.deptype in ('a', 'i')))) loop
        execute format('alter table %s owner to latansajogja_owner', r.name);
    end loop;
    for r in select p.oid::regprocedure as name from pg_proc p join pg_namespace n on n.oid = p.pronamespace
             left join pg_depend d on d.objid = p.oid and d.deptype = 'e'
             where n.nspname = 'public' and d.objid is null loop
        execute format('alter routine %s owner to latansajogja_owner', r.name);
    end loop;
end
$$;

-- The web runtime: data changes only. No ownership, CREATE, TRUNCATE, REFERENCES or TRIGGER.
revoke all on all tables in schema public from latansajogja_app;
grant select, insert, update, delete on all tables in schema public to latansajogja_app;
grant usage, select, update on all sequences in schema public to latansajogja_app;
alter default privileges for role latansajogja_owner in schema public
    grant select, insert, update, delete on tables to latansajogja_app;
alter default privileges for role latansajogja_owner in schema public
    grant usage, select, update on sequences to latansajogja_app;
