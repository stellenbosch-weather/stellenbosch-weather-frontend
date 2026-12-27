#!/bin/bash
# Run from the checkout root against a temporary copy of static files.
set -eu
root=$(mktemp -d)
modules=${APACHE_MODULES:-/usr/lib/apache2/modules}
mkdir "$root/site"
cp public/{.htaccess,index.html,index.js} "$root/site"
touch "$root/site/test.php"
cat > "$root/httpd.conf" <<EOF
ServerRoot "$root"
ServerName localhost
Listen 127.0.0.1:19873
PidFile "$root/httpd.pid"
ErrorLog "$root/error.log"
LoadModule mpm_event_module "$modules/mod_mpm_event.so"
LoadModule authz_core_module "$modules/mod_authz_core.so"
LoadModule headers_module "$modules/mod_headers.so"
DocumentRoot "$root/site"
<Directory "$root/site">
    AllowOverride FileInfo
    Require all granted
</Directory>
EOF
apache2 -X -f "$root/httpd.conf" &
pid=$!
trap 'kill "$pid" 2>/dev/null || true; wait "$pid" || true; cat "$root/error.log"; rm -rf "$root"' EXIT
headers() {
    curl -fsSI --retry 3 --retry-connrefused "http://127.0.0.1:19873/$1"
}
html=$(headers index.html)
grep -qi '^Content-Security-Policy-Report-Only:' <<< "$html"
grep -qi '^Content-Security-Policy: .*frame-ancestors' <<< "$html"
grep -qi '^Permissions-Policy:' <<< "$html"
if grep -qi '^Strict-Transport-Security:' <<< "$html"; then exit 1; fi
js=$(headers index.js)
grep -qi '^Cache-Control: public, max-age=3600' <<< "$js"
php=$(headers test.php)
if grep -qi '^Cache-Control:' <<< "$php"; then exit 1; fi
echo "Apache header checks passed."
