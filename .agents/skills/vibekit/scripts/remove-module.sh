#!/usr/bin/env bash
# Permanently deletes modules of the template that the finished app does not use, and lists every line elsewhere that
# still mentions them. It never deletes files that were built for the app.
# Usage: remove-module.sh tickets referrals ...          deletes the files of these modules, then lists the traces
#        remove-module.sh --check tickets referrals ...  only lists the traces, and fails while there are any
set -euo pipefail

MODULES='tickets referrals ai faq webhooks tokens legal impersonation passkeys oauth'
usage() { echo "Usage: remove-module.sh [--check] MODULE...   Modules: $MODULES" >&2; exit 2; }

CHECK=false
[ "${1:-}" != --check ] || { CHECK=true; shift; }
[ $# -gt 0 ] || usage
cd "$(git rev-parse --show-toplevel)"
[ ! -f config/vibekit.php ] || { echo "Error: run rename.sh first. This is the template itself." >&2; exit 1; }

# FILES: paths that belong to the module alone. TRACES: words that may not be left anywhere.
define() {
    case "$1" in
        tickets)
            FILES='SupportTicket|SupportMessage|/(Admin)?Ticket|(Store|Update)Ticket|create_support_tickets|pages/tickets/|ticket-conversation'
            TRACES='tickets?([^a-z]|$)|Tickets?([^a-z]|$)|SupportMessage|support_message|support_ticket|[^a-z ]support\.[a-z]'
            ;;
        referrals)
            FILES='Referral|create_referrals|pages/referrals/'
            TRACES='[Rr]eferral|REFERRAL|(^|[^p])referred'
            ;;
        ai)
            FILES='/Ai(Prompt|Run|Conversation|Response|Token|Rag)|(Execute|Store)AiRun|/Kb[A-Z]|IngestKb|Gemini|/gemini|pgvector_extension|create_ai_|create_knowledge_base|pages/ai/'
            TRACES='[Gg]emini|GEMINI|Ai(Prompt|Run|Conversation|Response|Token)|(^|[^a-zA-Z])(ai|AI)([^a-zA-Z]|$)|Kb[A-Z]|(^|[^a-z])kb[_.-]|[Pp]gvector|[Kk]nowledge base'
            ;;
        faq)
            FILES='/Faq|ListFaq|create_faq|pages/faq/'
            TRACES='[Ff]aq|FAQ'
            ;;
        webhooks)
            FILES='Webhook(Delivery|Endpoint|Service|Controller|Request|sTest)|DeliverWebhook|ListWebhook|create_webhooks|developer/webhooks'
            TRACES='[Ww]ebhook|WEBHOOK'
            ;;
        tokens)
            FILES='/TokenController|StoreTokenRequest|ScopedTokensTest|developer/tokens'
            TRACES='ScopedTokens|TokenController|developer[/.]tokens|api_tokens_max|API [Tt]okens?'
            ;;
        legal)
            FILES='/Legal|ListLegal|AcceptLegal|EnsureLegalAccepted|create_legal|pages/legal/'
            TRACES='[Ll]egal([^a-z]|$)|Legal[A-Z]'
            ;;
        impersonation)
            FILES='[Ii]mpersonation'
            TRACES='[Ii]mpersonat'
            ;;
        passkeys)
            FILES='[Pp]asskey'
            TRACES='[Pp]asskey|[Ww]eb[Aa]uthn|WEBAUTHN'
            ;;
        oauth)
            FILES='O[Aa]uth|oauth'
            TRACES='[Oo][Aa]uth|[Ss]ocialite'
            ;;
        *) usage ;;
    esac
}
for module in "$@"; do define "$module"; done

if ! $CHECK; then
    # The last commit that fresh-history.sh made holds the files of the template.
    TEMPLATE="$(git log --format=%H --grep='^docs: add the documentation$' | tail -1)"
    [ -n "$TEMPLATE" ] || { echo "Error: cannot tell the files of the template from yours, because the commit \"docs: add the documentation\" is missing. Delete the files by hand." >&2; exit 1; }
    [ -z "$(git status --porcelain)" ] || { echo "Error: commit your changes first, so that this can be undone." >&2; exit 1; }
    for module in "$@"; do
        define "$module"
        git ls-files -- app config database resources routes tests e2e | { grep -E "$FILES" || true; } | while IFS= read -r file; do
            if ! git cat-file -e "$TEMPLATE:$file" 2>/dev/null; then
                echo "kept $file, because it was built for this app"
                continue
            fi
            CHANGED=''
            git diff --quiet "$TEMPLATE" HEAD -- "$file" || CHANGED=' (it was changed for this app, so check what is lost)'
            git rm -q -- "$file"
            echo "deleted $file$CHANGED"
        done
    done

    # Tickets, referrals and webhooks share the table domain_events, which the tickets migration creates.
    USED=false
    for service in Ticket Referral Webhook; do [ ! -f "app/Services/${service}Service.php" ] || USED=true; done
    ! git grep -q DomainEvent -- app ':!app/Models/DomainEvent.php' || USED=true
    if ! $USED; then
        git rm -q --ignore-unmatch -- app/Models/DomainEvent.php 'database/migrations/*_create_domain_events_table.php'
    elif ! grep -rq "create('domain_events'" database/migrations; then
        cat >database/migrations/2026_12_22_234000_create_domain_events_table.php <<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domain_events', function (Blueprint $table): void {
            $table->id();
            $table->string('event_type', 64);
            $table->string('aggregate_type', 64);
            $table->string('aggregate_id', 64);
            $table->jsonb('payload');
            $table->timestamp('occurred_at');

            $table->index(['event_type', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_events');
    }
};
PHP
        git add database/migrations
        echo "kept the table domain_events, because other modules use it"
    fi
fi

LEFT=0
for module in "$@"; do
    define "$module"
    # Lock files and the generated API types follow from the code. LICENSE and agent files are not part of the app.
    FOUND="$(git grep -InE "$TRACES" -- ':!*.lock' ':!package-lock.json' ':!resources/js/types/api.d.ts' ':!LICENSE' ':!.gitignore' \
        ':!.agents' ':!.claude' ':!.mcp.json' ':!AGENTS.md' ':!CLAUDE.md' ':!docs/PLAN.md' ':!docs/FIRST_FEATURE.md' | cut -c1-220 || true)"
    [ -n "$FOUND" ] || { echo "$module: no traces"; continue; }
    LEFT=$((LEFT + $(wc -l <<<"$FOUND")))
    printf '\n%s: %s lines left\n%s\n' "$module" "$(wc -l <<<"$FOUND" | tr -d ' ')" "$FOUND"
done
! $CHECK || [ "$LEFT" -eq 0 ]
