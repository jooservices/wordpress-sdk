#!/bin/sh
# Seed the disposable site with a fixed user and role roster.
# Passwords come from the container environment and are never printed.
set -eu

: "${WP_FIXTURE_SITE_URL:?}"
: "${WP_FIXTURE_ADMIN_PASSWORD:?}"
: "${WP_FIXTURE_EDITOR_PASSWORD:?}"
: "${WP_FIXTURE_AUTHOR_PASSWORD:?}"
: "${WP_FIXTURE_SUBSCRIBER_PASSWORD:?}"
: "${WP_FIXTURE_REVIEWER_PASSWORD:?}"

if ! wp core is-installed --quiet; then
  wp core install \
    --url="$WP_FIXTURE_SITE_URL" \
    --title='JOOWP-13 disposable' \
    --admin_user=joowp13_admin \
    --admin_password="$WP_FIXTURE_ADMIN_PASSWORD" \
    --admin_email=joowp13-admin@example.invalid \
    --skip-email \
    --quiet
fi

wp user update joowp13_admin --role=administrator --skip-email --quiet
wp option update blogname 'JOOWP-13 disposable' --quiet
wp rewrite structure '/%postname%/' --hard --quiet
wp rewrite flush --hard --quiet

if ! wp role list --field=role | grep -qx joowp13_reviewer; then
  wp role create joowp13_reviewer 'JOOWP-13 Reviewer' --quiet
fi
wp cap add joowp13_reviewer read --quiet

ensure_user() {
  login="$1"
  email="$2"
  role="$3"
  password="$4"
  if wp user get "$login" --field=ID >/dev/null 2>&1; then
    wp user update "$login" --user_pass="$password" --role="$role" --skip-email --quiet
  else
    wp user create "$login" "$email" --user_pass="$password" --role="$role" --quiet
  fi
}

ensure_user joowp13_editor joowp13-editor@example.invalid editor "$WP_FIXTURE_EDITOR_PASSWORD"
ensure_user joowp13_author joowp13-author@example.invalid author "$WP_FIXTURE_AUTHOR_PASSWORD"
ensure_user joowp13_subscriber joowp13-subscriber@example.invalid subscriber "$WP_FIXTURE_SUBSCRIBER_PASSWORD"
ensure_user joowp13_reviewer joowp13-reviewer@example.invalid joowp13_reviewer "$WP_FIXTURE_REVIEWER_PASSWORD"

available="$(wp eval 'echo wp_is_application_passwords_available() ? "yes" : "no";' 2>/dev/null | tail -n 1 | tr -d '[:space:]')"
if [ "$available" != "yes" ]; then
  env_type="$(wp eval 'echo defined("WP_ENVIRONMENT_TYPE") ? WP_ENVIRONMENT_TYPE : "undefined";' 2>/dev/null | tail -n 1 | tr -cd '[:alnum:]-_')"
  printf '%s\n' "seed-site: application passwords are not available (environment ${env_type:-unknown})" >&2
  exit 1
fi

wp user list --fields=user_login,roles --format=csv
printf '%s\n' '---roles---'
wp role list --field=role
