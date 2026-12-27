# Hostinger Auto-Deployment Guide (`rasturant.vencon.com.bd`)

## ১. ডাটাবেজ ইমপোর্ট (Hostinger hPanel)
1. **hPanel → Databases → Management**-এ গিয়ে একটি নতুন MySQL Database, Username এবং Password তৈরি করুন।
2. **phpMyAdmin** খুলে আপনার লোকাল `Hostinger-Deploy\biriyani_rn_road.sql` ফাইলটি ইমপোর্ট করুন।
   *(এতে RN Road ব্রাঞ্চ, Biriyani ক্যাটাগরি, ৩টি প্রোডাক্ট, ডিসকাউন্ট, Cash Counter, Head Chef এবং ৪ জন ওয়েটার রেডি অবস্থায় আছে।)*

## ২. GitHub থেকে অটো-ডিপ্লয় সেটআপ (Hostinger Git)
1. **hPanel → Websites → Manage (`rasturant.vencon.com.bd`) → Advanced → Git**-এ যান।
2. **Create a New Repository**:
   - **Repository:** `https://github.com/farazulvencon-star/rasturant.git`
   - **Branch:** `main`
   - **Install Path:** খালি রাখুন (যাতে সাবডোমেইনের `public_html`-এ সরাসরি আসে; রুট `.htaccess` অটো `public/`-এ ফরওয়ার্ড করবে)।
3. **Auto Deployment** চালু করুন এবং প্রদত্ত **Webhook URL** কপি করে GitHub-এর `Settings → Webhooks → Add webhook`-এ (`Content type: application/json`) যুক্ত করুন। এরপর থেকে GitHub-এ `git push` করলেই Hostinger অটো আপডেট নেবে।

## ৩. প্রথমবার সার্ভার সেটআপ (Hostinger SSH / Terminal থেকে ১ বার)
Hostinger hPanel → **Advanced → SSH Access** থেকে টার্মিনালে ঢুকে `domains/rasturant.vencon.com.bd/public_html` ফোল্ডারে নিচের কমান্ডগুলো একবার চালান:

```bash
cp .env.hostinger.example .env
nano .env   # এখানে DB_DATABASE, DB_USERNAME, DB_PASSWORD বসান
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan storage:link
chmod -R 775 storage bootstrap/cache
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
```

> **নোট:** যেহেতু `public/build` ইতিমধ্যেই GitHub-এ যুক্ত আছে, তাই Hostinger সার্ভারে Node বা `yarn build` চালানোর প্রয়োজন হবে না।

## টেবিল QR পেজ ও EPS পেমেন্ট চালু করা

`main`-এ মার্জ করলেই কোড লাইভ হয়, তাই আগে ডাটাবেজের ব্যাকআপ নিন। এরপর সার্ভারে একবার:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force      # নতুন online_payments টেবিল
nano .env                        # নিচের EPS মানগুলো বসান (GitHub-এ কখনো নয়)
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
```

```env
EPS_ENABLED=true
EPS_SANDBOX=true                 # পরীক্ষা শেষে false
EPS_MERCHANT_ID=
EPS_STORE_ID=
EPS_USERNAME=
EPS_PASSWORD=
EPS_HASH_KEY=
```

1. **Settings → Table QR Ordering**-এ ওয়াইফাই, WhatsApp নম্বর ও Google রিভিউ লিংক দিন। কোনো ঘর খালি রাখলে সেই বাটন দেখাবে না।
2. hPanel → **Cron Jobs**-এ প্রতি মিনিটে `php artisan schedule:run` দিন (আগে না থাকলে)। কাস্টমার পেমেন্টের পর ব্রাউজার বন্ধ করলেও এতে বিল মিটবে।
3. রসিদ সেই রেজিস্টার থেকে বের হবে যেখানে POS স্ক্রিন খোলা আছে এবং Qintrix প্রিন্টার সেট করা।
4. Sandbox-এ সফল, বাতিল ও ব্যর্থ পেমেন্ট পরীক্ষা করে তারপর `EPS_SANDBOX=false` করুন, আর ছোট অঙ্কের একটি আসল পেমেন্ট দিয়ে মিলিয়ে নিন।

### টেবিল কার্ড প্রিন্ট

**Tables → Print table cards** থেকে সব টেবিলের কার্ড একসঙ্গে প্রিন্ট করুন। প্রতিটি কার্ডে ওয়াইফাই QR এবং শুধু ওই টেবিলের নিজস্ব QR থাকে। ওয়াইফাইয়ের নাম বা পাসওয়ার্ড বদলালে কার্ড আবার প্রিন্ট করতে হবে।
