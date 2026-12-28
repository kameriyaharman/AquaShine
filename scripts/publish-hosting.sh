#!/bin/sh
# Commits release/aquashine to the hosting-build branch. The cron job on BigRock (deploy/bigrock-deploy.sh)
# puts the newest commit there live at beuniques2.com. Run scripts/make-release.sh first.
set -eu
cd "$(dirname "$0")/.."
from=$(git rev-parse --short=7 HEAD)
export GIT_INDEX_FILE="$PWD/release/index"
rm -f "$GIT_INDEX_FILE"

git fetch -q --depth 1 origin hosting-build
old=$(git rev-parse FETCH_HEAD)

cd release/aquashine
# .gitignore would leave out vendor and the build. The server makes its own bootstrap/cache.
rm -rf .gitignore .github bootstrap/cache/*.php
# Shows at /build/version.txt which main commit is live.
echo "$from" > public/build/version.txt
git --git-dir=../../.git --work-tree=. -c core.safecrlf=false add -A -f .
tree=$(git --git-dir=../../.git write-tree)

if [ "$tree" = "$(git --git-dir=../../.git rev-parse "$old^{tree}")" ]; then
    echo "beuniques2.com already has this version."
    exit 0
fi
new=$(git --git-dir=../../.git commit-tree "$tree" -p "$old" -m "Hosting build of main $from for beuniques2.com (BigRock)")
git --git-dir=../../.git push origin "$new:refs/heads/hosting-build"
echo "Sent to hosting-build. The hosting picks it up within 3 minutes."
