#!/bin/bash
set -e
cd "$(dirname "$0")"
echo "==> [deploy-sync] Syncing public/ assets to public_html ..."
rsync -a --exclude=index.php --exclude=.htaccess --exclude=/uploads --exclude=/storage public/ ../

# Uploads are saved in madar/public/uploads, but the site is served from public_html.
# public_html/uploads must be a link to that folder, not a copy, or new images never show.
if [ ! -L ../uploads ]; then
  echo "==> [deploy-sync] Linking public_html/uploads to public/uploads ..."
  mkdir -p public/uploads
  if [ -d ../uploads ]; then
    rsync -a ../uploads/ public/uploads/
    rm -rf ../uploads
  fi
  ln -s "$(pwd)/public/uploads" ../uploads
fi
echo "==> [deploy-sync] Rebuilding Tailwind CSS ..."
if [ -f "tailwind.config.js" ] && [ -x "$HOME/tw-tools/tailwindcss" ]; then
  mkdir -p "$HOME/tw-tools/tmp"
  TMPDIR="$HOME/tw-tools/tmp" "$HOME/tw-tools/tailwindcss" -i resources/css/app-tw.css -o public/tw-build.css --minify
  cp public/tw-build.css ../tw-build.css
else
  echo "    (skipped: tailwind.config.js or tw-tools/tailwindcss not found)"
fi
echo "==> [deploy-sync] Clearing Laravel caches ..."
php artisan view:clear
php artisan config:clear
php artisan route:clear
echo "==> [deploy-sync] Done."
