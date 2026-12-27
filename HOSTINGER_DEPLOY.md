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
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
```

1. **Settings → Table QR Ordering**-এ ওয়াইফাই, WhatsApp নম্বর ও Google রিভিউ লিংক দিন। কোনো ঘর খালি রাখলে সেই বাটন দেখাবে না।
2. hPanel → **Cron Jobs**-এ প্রতি মিনিটে `php artisan schedule:run` দিন (আগে না থাকলে)। কাস্টমার পেমেন্টের পর ব্রাউজার বন্ধ করলেও এতে বিল মিটবে।
3. রসিদ সেই রেজিস্টার থেকে বের হবে যেখানে POS স্ক্রিন খোলা আছে এবং Qintrix প্রিন্টার সেট করা।
4. **Settings → Payment gateway**-এ EPS-এর তথ্য দিয়ে Save করুন, তারপর **Test connection** চাপুন। Password ও Hash key এনক্রিপ্ট হয়ে জমা থাকে, পরে আর দেখানো হয় না। `.env`-এ EPS-এর কিছু লিখতে হয় না।
5. আগে Sandbox-এ সফল, বাতিল ও ব্যর্থ পেমেন্ট পরীক্ষা করুন (রেস্টুরেন্ট বন্ধ থাকা অবস্থায়, কারণ টেস্ট পেমেন্টেও আসল বিল বন্ধ হয়)। তারপর Live করে ছোট অঙ্কের একটি আসল পেমেন্ট মিলিয়ে নিন।
6. সার্ভারের `APP_KEY` বদলালে জমা রাখা Password ও Hash key আবার বসাতে হবে।

### টেবিল কার্ড প্রিন্ট

নতুন টেবিল Active করে যোগ করলেই তার QR কার্ড নিজে থেকে খুলবে। **Tables → Print table cards** থেকে একটা বা সব কার্ড প্রিন্ট করা যায়। প্রতি কার্ডে একটাই QR। WhatsApp, রিভিউ লিংক বা ওয়াইফাই বদলালে কার্ড আবার ছাপাতে হয় না। টেবিলের QR "Regenerate" করলে শুধু ওই টেবিলের কার্ড আবার ছাপাতে হবে।

### সময়-বাঁধা গেস্ট ওয়াইফাই (MikroTik RouterOS 7)

1. **Settings → Table QR Ordering**-এ ওয়াইফাইয়ের নাম দিন, Timed guest Wi-Fi চালু করুন, সময় (মিনিট) ও আবার কানেক্টের বিরতি (ঘণ্টা) দিয়ে Save করুন।
2. **Download router script** চেপে `mikrotik-guest-wifi.rsc` নিন। এতে গোপন কী আছে, কাউকে দেবেন না।
3. রাউটারে আগে ব্যাকআপ নিন (`/system backup save name=before-guest-wifi`)। তারপর ফাইলটি আপলোড করে `/import file-name=mikrotik-guest-wifi.rsc` চালান। Device-mode আটকালে hotspot, fetch ও scheduler অনুমতি দিন।
4. একই নামে পাসওয়ার্ড ছাড়া (open) আলাদা একটি SSID বানিয়ে তার interface `bridge-guest`-এ যোগ করুন। POS-এর ওয়াইফাই আলাদা ও পাসওয়ার্ডসহ থাকবে।
5. সেটিংস পেজে "Router connected" দেখালে একটি ফোনে ৫ মিনিটের সময় দিয়ে পরীক্ষা করুন।

সার্ভারের `APP_KEY` বদলালে স্ক্রিপ্টের কী বদলে যাবে, তখন রাউটারের `table-wifi-sync` স্ক্রিপ্টে নতুন কী বসাতে হবে।
