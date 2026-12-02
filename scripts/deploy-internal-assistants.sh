#!/usr/bin/env bash
set -euo pipefail
cd /mnt/c/Users/guo/Desktop/center-master
host=ai-gemsbaby-prod
remote=/www/wwwroot/ai.gemsbaby.com
ssh "$host" 'set -eu; cd /www/wwwroot/ai.gemsbaby.com; mkdir -p /www/backup/ai.gemsbaby.com; tar -czf /www/backup/ai.gemsbaby.com/internal-assistants-$(date +%Y%m%d-%H%M%S).tgz routes/web.php public/build/manifest.json resources/js/user/views/assets/GoofishAssistantPromo.vue resources/js/user/views/assets/XhsAssistantPromo.vue resources/js/user/views/settings/XhsAssistant.vue; mkdir -p storage/app/private/internal-assistants resources/js/user/components'
rsync -az app/Http/Controllers/User/InternalAssistantDownloadController.php "$host:$remote/app/Http/Controllers/User/"
rsync -az routes/web.php "$host:$remote/routes/"
rsync -az resources/js/user/components/InternalAssistantDownload.vue "$host:$remote/resources/js/user/components/"
rsync -az resources/js/user/views/assets/GoofishAssistantPromo.vue resources/js/user/views/assets/XhsAssistantPromo.vue "$host:$remote/resources/js/user/views/assets/"
rsync -az resources/js/user/views/settings/XhsAssistant.vue "$host:$remote/resources/js/user/views/settings/"
rsync -az public/build/ "$host:$remote/public/build/"
rsync -az storage/app/private/internal-assistants/ "$host:$remote/storage/app/private/internal-assistants/"
ssh "$host" 'set -eu; cd /www/wwwroot/ai.gemsbaby.com; php -l app/Http/Controllers/User/InternalAssistantDownloadController.php; php artisan route:clear; php artisan view:clear; chown -R apache:apache storage/app/private/internal-assistants public/build; chmod 750 storage/app/private/internal-assistants; chmod 640 storage/app/private/internal-assistants/*.zip; php artisan route:list --path=user/internal-assistants; sha256sum storage/app/private/internal-assistants/*.zip'
