#!/bin/sh
set -e

# FRANKENPHP_MODE: classic | worker (REQ-DEMO-010). Default: worker.
MODE="${FRANKENPHP_MODE:-worker}"
# docker-compose.yml mounts docker/frankenphp at /etc/frankenphp/demo (edits apply on restart, no rebuild); the image
# keeps its own copies for a run without that mount.
DIR=/etc/frankenphp
[ -f /etc/frankenphp/demo/Caddyfile ] && DIR=/etc/frankenphp/demo
case "$MODE" in
	classic)
		CONFIG="$DIR/Caddyfile.dev"
		;;
	worker)
		CONFIG="$DIR/Caddyfile"
		;;
	*)
		echo "Unknown FRANKENPHP_MODE=$MODE (expected classic|worker)" >&2
		exit 1
		;;
esac
echo "FrankenPHP mode: $MODE"

git config --global --add safe.directory /app 2>/dev/null || true
git config --global --add safe.directory /var/artifact-kit-bundle 2>/dev/null || true

mkdir -p /app/var/cache /app/var/log /app/var/artifacts
chmod -R 777 /app/var 2>/dev/null || true

if [ ! -f /app/.env ]; then
	cp /app/.env.example /app/.env
fi

# set_env NAME VALUE: writes NAME=VALUE into .env (replacing an empty NAME=).
set_env() {
	if grep -q "^$1=" /app/.env; then
		sed -i "s|^$1=.*|$1=$2|" /app/.env
	else
		echo "$1=$2" >> /app/.env
	fi
}

# A random APP_SECRET per checkout: nothing secret-like is committed.
if ! grep -q '^APP_SECRET=..*' /app/.env; then
	set_env APP_SECRET "$(php -r 'echo bin2hex(random_bytes(16));')"
fi

# A random password for the demo users per checkout (printed by `make users`).
if ! grep -q '^DEMO_PASSWORD=..*' /app/.env; then
	set_env DEMO_PASSWORD "$(php -r 'echo bin2hex(random_bytes(8));')"
fi

if [ ! -f /app/vendor/autoload_runtime.php ]; then
	echo "vendor not found, running composer install..."
	if ! composer install --no-interaction --working-dir=/app; then
		echo "composer install failed; the container stays up for debugging."
		exec tail -f /dev/null
	fi
fi

# The ticket key of the content route (contract 4.1): made per checkout by the kit's own command, kept in .env only.
if ! grep -q '^ARTIFACT_KIT_TICKET_KEY=..*' /app/.env; then
	KEY="$(php /app/bin/console nowo:artifact-kit:generate-key --no-interaction 2>/dev/null | tail -n 1 || true)"
	if [ -z "$KEY" ]; then
		KEY="$(php -r 'echo base64_encode(random_bytes(32));')"
	fi
	set_env ARTIFACT_KIT_TICKET_KEY "$KEY"
fi

php /app/bin/console assets:install public --no-interaction >/dev/null 2>&1 || true
php /app/bin/console doctrine:database:create --if-not-exists --no-interaction 2>/dev/null || true
# The kit's tables (artifacts, versions, open reads, the gate row) come from its read-only mapping; the demo has no
# entities of its own (teams and roles are fixed in App\Artifact\Teams).
php /app/bin/console doctrine:schema:update --force --no-interaction 2>/dev/null || true

exec frankenphp run --config "$CONFIG" --adapter caddyfile
