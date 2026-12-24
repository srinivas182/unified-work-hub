<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 32B (ADR-0087): the general ledger. Entries and their lines can only
 * be added: a mistake is put right with a reversal. The database itself
 * refuses unbalanced entries, changes, deletions and anything dated in a
 * closed month; only the schema owner (migrations, a group restore) is exempt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acc_books', function (Blueprint $table): void {
            $table->unsignedBigInteger('next_entry')->default(1);
        });

        Schema::create('acc_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('number', 20);
            $table->date('date');
            $table->string('kind', 20); // manual, opening, invoice, credit_note, payment, supplier_invoice, reversal
            $table->string('source_type', 30)->nullable();
            $table->uuid('source_id')->nullable();
            $table->string('memo', 300);
            $table->uuid('reverses_id')->nullable();
            $table->uuid('reversed_by_id')->nullable();
            $table->bigInteger('total_minor');
            $table->uuid('posted_by')->nullable(); // null: posted by the platform
            $table->timestamp('created_at');
            $table->unique(['company_id', 'number']);
            $table->index(['group_id', 'company_id', 'date']);
            $table->index(['company_id', 'source_type', 'source_id']);
        });
        Rls::enable('acc_entries', companyScoped: true);
        DB::statement("CREATE UNIQUE INDEX acc_entries_source ON acc_entries (company_id, kind, source_type, source_id) WHERE source_id IS NOT NULL AND kind <> 'reversal'");

        Schema::create('acc_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('entry_id');
            $table->uuid('account_id');
            $table->date('date');
            $table->bigInteger('debit_minor')->default(0);
            $table->bigInteger('credit_minor')->default(0);
            $table->string('description', 300)->nullable();
            $table->string('contact_type', 10)->nullable(); // client, supplier
            $table->uuid('contact_id')->nullable();
            $table->string('vat_code', 10)->nullable();
            $table->unsignedSmallInteger('position');
            $table->foreign('entry_id')->references('id')->on('acc_entries');
            $table->foreign('account_id')->references('id')->on('acc_accounts');
            $table->index(['company_id', 'account_id', 'date']);
            $table->index('entry_id');
        });
        Rls::enable('acc_lines', companyScoped: true);
        DB::statement('ALTER TABLE acc_lines ADD CONSTRAINT acc_lines_one_side CHECK (debit_minor >= 0 AND credit_minor >= 0 AND (debit_minor = 0) <> (credit_minor = 0))');

        DB::unprepared(<<<'SQL'
            -- The schema owner (migrations, a group restore) may maintain the ledger; nobody else may change it.
            CREATE OR REPLACE FUNCTION acc_is_owner(tbl regclass) RETURNS boolean LANGUAGE sql STABLE AS $$
              SELECT (SELECT relowner FROM pg_class WHERE oid = tbl) = (SELECT oid FROM pg_roles WHERE rolname = current_user)
                  OR (SELECT rolsuper FROM pg_roles WHERE rolname = current_user)
            $$;

            CREATE OR REPLACE FUNCTION acc_lines_balanced() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE bad uuid;
            BEGIN
              IF acc_is_owner(TG_RELID) THEN RETURN NULL; END IF;
              SELECT l.entry_id INTO bad FROM acc_lines l
                WHERE l.entry_id IN (SELECT DISTINCT entry_id FROM new_lines)
                GROUP BY l.entry_id
                HAVING sum(l.debit_minor) <> sum(l.credit_minor) OR count(*) < 2 OR sum(l.debit_minor) = 0
                LIMIT 1;
              IF bad IS NOT NULL THEN
                RAISE EXCEPTION 'ledger entry % does not balance', bad USING ERRCODE = 'check_violation';
              END IF;
              RETURN NULL;
            END $$;
            CREATE TRIGGER acc_lines_balanced AFTER INSERT ON acc_lines REFERENCING NEW TABLE AS new_lines
              FOR EACH STATEMENT EXECUTE FUNCTION acc_lines_balanced();

            CREATE OR REPLACE FUNCTION acc_lines_fixed() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
              IF acc_is_owner(TG_RELID) THEN RETURN COALESCE(NEW, OLD); END IF;
              RAISE EXCEPTION 'ledger lines cannot be changed; post a reversal' USING ERRCODE = 'insufficient_privilege';
            END $$;
            CREATE TRIGGER acc_lines_fixed BEFORE UPDATE OR DELETE ON acc_lines FOR EACH ROW EXECUTE FUNCTION acc_lines_fixed();

            CREATE OR REPLACE FUNCTION acc_entries_fixed() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
              IF acc_is_owner(TG_RELID) THEN RETURN COALESCE(NEW, OLD); END IF;
              IF TG_OP = 'UPDATE' AND OLD.reversed_by_id IS NULL AND NEW.reversed_by_id IS NOT NULL
                 AND (to_jsonb(NEW) - 'reversed_by_id') = (to_jsonb(OLD) - 'reversed_by_id') THEN
                RETURN NEW; -- the one change allowed: marking an entry reversed
              END IF;
              RAISE EXCEPTION 'ledger entries cannot be changed; post a reversal' USING ERRCODE = 'insufficient_privilege';
            END $$;
            CREATE TRIGGER acc_entries_fixed BEFORE UPDATE OR DELETE ON acc_entries FOR EACH ROW EXECUTE FUNCTION acc_entries_fixed();

            CREATE OR REPLACE FUNCTION acc_entries_open_month() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE locked date;
            BEGIN
              IF acc_is_owner(TG_RELID) THEN RETURN NEW; END IF;
              SELECT lock_date INTO locked FROM acc_books WHERE company_id = NEW.company_id;
              IF locked IS NOT NULL AND NEW.date <= locked THEN
                RAISE EXCEPTION 'the books are closed up to %', locked USING ERRCODE = 'check_violation';
              END IF;
              RETURN NEW;
            END $$;
            CREATE TRIGGER acc_entries_open_month BEFORE INSERT ON acc_entries FOR EACH ROW EXECUTE FUNCTION acc_entries_open_month();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_lines');
        Schema::dropIfExists('acc_entries');
        DB::unprepared('DROP FUNCTION IF EXISTS acc_lines_balanced(); DROP FUNCTION IF EXISTS acc_lines_fixed(); DROP FUNCTION IF EXISTS acc_entries_fixed(); DROP FUNCTION IF EXISTS acc_entries_open_month(); DROP FUNCTION IF EXISTS acc_is_owner(regclass);');
        Schema::table('acc_books', function (Blueprint $table): void {
            $table->dropColumn('next_entry');
        });
    }
};
