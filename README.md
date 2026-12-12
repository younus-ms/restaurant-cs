# مساعد طلبات المطاعم / Restaurant Order Assistant

![screenshot](docs/screenshot.png)

---

## العربية

### ما هو المشروع

نظام خدمة عملاء لمطعم: العميل يدخل برقم موبايله، ويسأل مساعد آلي عن الطلبات والمنيو، وفيه لوحة إدارة للمطعم. Node.js بدون حزم خارجية، وقاعدة البيانات ملف JSON.

الصورة اللي فوق من التشغيل الفعلي: شاشة الدخول التجريبية للمطعم (النسخة التجريبية بتاخد رقم موبايل بدل رقم واتساب حقيقي).

### اللي بيعمل

- بوابة عميل برقم الموبايل، ومحادثة مع مساعد الطلبات.
- `src/nlu.js` لتحليل كلام العميل، و`src/bot.js` للردود، و`src/llm.js` لاختياري لموديل خارجي.
- بيانات تجريبية للمنيو والطلبات (`src/seed.js`)، وقاعدة `src/db.js`.
- لوحة إدارة للمطعم على `/admin.html`.
- اختبارات: `node --test test/bot.test.js test/api.test.js`.

### التشغيل

```bash
node src/server.js          # ثم افتح http://localhost:3100
PORT=3200 node src/server.js
npm test
npm run reset-data          # يمسح data/db.json
```

### اللي اتجرّب واللي ما اتجرّبش

اتجرّب هنا في 12 ديسمبر 2026 على Node 22.24 لينكس:

- تشغيل السيرفر على بورت 3100، وفتح الصفحة. الصورة فوق من التشغيل الفعلي (شاشة الدخول).
- المحاولة على لوحة `/admin.html` في الجلسة دي ما كملتش (الصفحة ما حمّلتش في المهلة)، فما فيش صورة ليها هنا.

ما اتجرّبش:

- `npm test` ما اتشغّلش في الجلسة دي.
- مافيش رقم واتساب حقيقي ولا تكامل مع واتساب.
- مافيش مفتاح موديل، فالمسار الاختياري لـ LLM ما اتجرّبش.
- مافيش محادثة كاملة مع عميل حقيقي ولا طلب حقيقي.

### الملفات الجاهزة على Drive

https://drive.google.com/drive/folders/1w56mXOXMnU4M76E5cgaNfFFcEN8SMSB4

- `matam-ai-restaurants.zip` نسخة السيرفر
- `matam-ai-wordpress.zip` نسخة ووردبريس
- `matam-ai-wp-screenshots.zip` صور النسخة دي

---

## English

### What this is

A restaurant customer service system: the customer enters with a phone number and talks to an assistant about orders and the menu, with an admin console for the restaurant. Node.js with no external packages, and a JSON file database.

The image above is a real run: the restaurant's demo entry screen (the demo takes a phone number instead of a real WhatsApp number).

### What works

- A customer gate by phone number and a conversation with the order assistant.
- `src/nlu.js` for parsing what the customer says, `src/bot.js` for replies, and `src/llm.js` for an optional external model.
- Demo menu and order data (`src/seed.js`), and `src/db.js` for storage.
- A restaurant admin console at `/admin.html`.
- Tests: `node --test test/bot.test.js test/api.test.js`.

### How to run

```bash
node src/server.js          # then open http://localhost:3100
PORT=3200 node src/server.js
npm test
npm run reset-data          # deletes data/db.json
```

### What was tested and what was not

Tested here on December 12, 2026, on Node 22.24 on Linux:

- Ran the server on port 3100 and opened the page. The image above is that run (the entry screen).
- The attempt to load `/admin.html` in this session did not finish (the page did not load within the timeout), so there is no image of it here.

Not tested:

- `npm test` was not run in this session.
- No real WhatsApp number and no WhatsApp integration.
- No model key, so the optional LLM path was not exercised.
- No full conversation with a real customer and no real order.

### Files on Drive

https://drive.google.com/drive/folders/1w56mXOXMnU4M76E5cgaNfFFcEN8SMSB4

- `matam-ai-restaurants.zip`: the server build
- `matam-ai-wordpress.zip`: the WordPress build
- `matam-ai-wp-screenshots.zip`: screenshots of that build
