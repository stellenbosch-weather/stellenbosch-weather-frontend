#!/bin/bash
set -e
# Run both hourly collectors even if one fails.

cd -P -- "$(dirname -- "$0")"

# Sonbesie
status=0
"${WEATHER_PYTHON:-python}" ./sonbesie/THourHTML.py || status=$?
"${WEATHER_PYTHON:-python}" ./sonbesie/ThermocoupleHTML.py || status=$?
exit "$status"
