#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"

export SHOTS_IMAGE="${IMAGE:-musicparty:smoke}"
export SHOTS_APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
export SHOTS_APP_URL="http://musicparty.shots.test:18081"
export SHOTS_OAUTH_URL="http://oauth.shots.test:19001"
export SHOTS_OUT="${SHOTS_OUT:-$(cd ../.. && pwd)/site/public/screenshots}"
COMPOSE=(docker compose -p mp-screenshots -f docker-compose.yml)

browser_tmp="$(mktemp -d)"
export TMPDIR="$browser_tmp"
cleanup() {
    rm -rf "$browser_tmp"
    rm -rf /tmp/.com.google.Chrome.* /tmp/com.google.Chrome.* /tmp/scoped_dir* 2>/dev/null || true
    if [ "${KEEP:-0}" != "1" ]; then
        "${COMPOSE[@]}" down -v >/dev/null 2>&1 || true
    fi
}
trap cleanup EXIT

"${COMPOSE[@]}" down -v >/dev/null 2>&1 || true
"${COMPOSE[@]}" up -d

code=""
for _ in $(seq 1 90); do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 3 -H "Host: musicparty.shots.test:18081" http://127.0.0.1:18081/api/v1/ping || true)"
    [ "$code" = "200" ] && break
    sleep 2
done
[ "$code" = "200" ] || { echo "App never became ready"; "${COMPOSE[@]}" logs app | tail -n 50; exit 1; }

"${COMPOSE[@]}" exec -T app php artisan migrate --force
"${COMPOSE[@]}" exec -T app php artisan db:seed --force
"${COMPOSE[@]}" exec -T app php artisan site:demo
"${COMPOSE[@]}" exec -T app php artisan tinker --execute '
    \Illuminate\Database\Eloquent\Model::unguard();
    $provider = \App\Models\SocialProvider::whereCode("laravelpassport")->firstOrFail();
    $provider->forceFill(["enabled" => true, "auth_enabled" => true])->save();
    foreach (["client_id" => "shots-client", "client_secret" => "shots-secret", "host" => "'"${SHOTS_OAUTH_URL}"'"] as $code => $value) {
        $provider->settings()->whereCode($code)->firstOrFail()->forceFill(["value" => $value])->save();
    }
    foreach (["Aria", "Bex", "Cato", "Dune", "Ember", "Fenn", "Gus", "Halo"] as $nickname) {
        $user = \App\Models\User::whereNickname($nickname)->firstOrFail();
        $account = \App\Models\LinkedAccount::firstOrNew(["social_provider_id" => $provider->id, "external_id" => "smoke-".strtolower($nickname)]);
        $account->forceFill(["user_id" => $user->id, "name" => $nickname])->save();
    }
    \App\Models\User::whereNickname("Aria")->firstOrFail()->grantRole(\App\Models\Role::whereCode("admin")->firstOrFail());
'

[ -d node_modules/@playwright ] || npm install --no-audit --no-fund
npx playwright install chromium
mkdir -p "$SHOTS_OUT"
npx playwright test
