#!/bin/bash
# Start command of the "cron" service: runs the Laravel scheduler every minute
# (selfie requests, exit reminders, auto check-out, old location cleanup).
while [ true ]
do
    echo "Running the scheduler..."
    php artisan schedule:run --verbose --no-interaction &
    sleep 60
done
