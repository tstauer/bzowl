#!/usr/bin/env bash
# Plays matches on a real game server with the plugin and checks that a real BZOWL has them.
# Everything runs in containers of its own, with a database of its own. Needs the source of
# BZFlag 2.4 in ./bzflag and the image of the php service (make build).
#
#   gameserver/trial/run.sh [scenario ...]      the scenarios are in trial.py, default: all
set -euo pipefail
cd "$(dirname "$0")/../.."

name=bzowl-trial
scenarios=${*:-settings whole_match outage unchecked score_limit stopped wrong_token names_off practice silence}
work=$(mktemp -d)
cleanup() {
    docker rm -f $name-php $name-web >/dev/null 2>&1 || true
    for scenario in $scenarios; do docker rm -f $name-$scenario >/dev/null 2>&1 || true; done
    docker network rm $name >/dev/null 2>&1 || true
    rm -rf "$work"
}
trap cleanup EXIT

docker build -q -f gameserver/Dockerfile --target trial --build-context bzflag=bzflag -t bzowl-plugin-trial . >/dev/null

echo "Starting a website..."
docker network create $name >/dev/null
docker run -d --name $name-php --network $name --network-alias php \
    -e APP_ENV=test -e APP_DEBUG=0 -e XDEBUG_MODE=off -e DATABASE_URL=sqlite:////tmp/trial.db \
    -v "$PWD":/var/www/html:ro --tmpfs /var/www/html/var:mode=1777 bzowl-php:latest >/dev/null
docker run -d --name $name-web --network $name --network-alias web \
    -v "$PWD/docker/nginx/nginx.conf":/etc/nginx/conf.d/default.conf:ro -v "$PWD/public":/var/www/html/public:ro nginx:alpine >/dev/null
website() { docker exec -u www-data $name-php "$@"; }
website php bin/console doctrine:schema:create -q
website php gameserver/trial/seed.php
token() { website php bin/console app:server:token "$1" | grep -oE '\b[0-9a-f]{64}\b'; }
# The first request takes long, and the fast clock of the game server gives it less than one second.
for _ in 1 2 3; do docker exec $name-web wget -qO- --post-data '{}' http://127.0.0.1/api/v1/matches/lineup >/dev/null 2>&1 || true; done
docker exec $name-web wget -qO- --header "Authorization: Bearer $(token whole_match)" http://127.0.0.1/api/v1/teams >/dev/null

echo "Playing..."
for scenario in $scenarios; do
    token=none
    case $scenario in whole_match | outage | unchecked | score_limit | stopped) token=$(token $scenario) ;; esac
    docker run --name $name-$scenario --network $name -e TOKEN="$token" bzowl-plugin-trial \
        python3 -u trial.py $scenario >"$work/$scenario.log" 2>&1 &
done
failed=0
for job in $(jobs -p); do wait "$job" || failed=1; done
tail -n 45 "$work"/*.log | grep -v '^$'
[ $failed = 0 ] || exit 1
case $scenarios in *whole_match*outage*unchecked*score_limit*stopped*) ;; *) exit 0 ;; esac

matches=$(website php bin/console dbal:run-sql --no-interaction \
    "SELECT m.type, r.team_color, r.score, (SELECT COUNT(*) FROM bzowl_match_participation p WHERE p.match_result_id = r.id) AS players, r.new_rating
     FROM bzowl_match m JOIN bzowl_match_result r ON r.match_id = m.id ORDER BY m.type, r.id")
echo "$matches"
[ "$(echo "$matches" | grep -cE ' (official|fun) ')" = 10 ] || { echo "The website should have five matches with two sides each."; exit 1; }
echo "ok  all five matches are on the match list"

maps=$(website php bin/console dbal:run-sql --no-interaction "SELECT map, COUNT(*) AS matches FROM bzowl_match_report GROUP BY map")
echo "$maps" | grep -qE ' hix +1 ' && echo "$maps" | grep -qE ' small +4 ' || { echo "$maps"; echo "One match should be on the map hix, and four on small."; exit 1; }
echo "ok  every match has its map"
