<div dir="rtl">

# مساعد طلبات المطاعم

</div>

# Restaurant Order Assistant

> **نظام خدمة عملاء لمطعم: مساعد آلي للطلبات ولوحة إدارة.**
>
> A restaurant customer-service system: an order assistant and an admin panel.

<div dir="rtl">

## عن المشروع

نظام خدمة عملاء لمطعم: العميل بيدخل برقم موبايله ويسأل المساعد الآلي عن المنيو والطلبات، وفيه لوحة إدارة للمطعم. بـNode بدون حزم خارجية، والبيانات في ملف JSON. موجّه للمطاعم الصغيرة اللي عايزة استقبال طلبات وأسئلة بشكل مرتب بدون نظام كبير ولا اشتراك.

</div>

## About

A restaurant customer-service system: the customer enters a phone number and asks the assistant about the menu and orders, with an admin panel for the restaurant. Built with Node and no external packages, data in a JSON file. For small restaurants that want orders and questions handled tidily without a heavy system or a subscription.

<div dir="rtl">

## لقطات من التطبيق

</div>

<table>
<tr><td align="center"><img src="docs/screenshots/01-home.png" width="440" alt="Entry screen"><br><sub>شاشة الدخول للمطعم · Entry screen</sub></td><td align="center"><img src="docs/screenshots/02-chat.png" width="440" alt="Chat"><br><sub>المحادثة · Chat</sub></td></tr>
<tr><td align="center"><img src="docs/screenshots/03-mobile.png" width="440" alt="Mobile view"><br><sub>على الموبايل · Mobile view</sub></td><td></td></tr>
</table>

<div dir="rtl">

## المزايا

- محادثة طلبات بالعربي مع أسئلة متكررة
- منيو وأصناف وأسعار قابلة للتعديل
- لوحة إدارة للمطعم
- تخزين بسيط في ملف JSON بدون قاعدة بيانات
- بدون حزم خارجية، فالتشغيل مباشر
- يعمل على الشبكة المحلية

</div>

## Features

- Arabic order chat with common questions
- Editable menu, items and prices
- An admin panel for the restaurant
- Simple JSON-file storage with no database
- No external packages, so it starts as-is
- Runs on a local network

<div dir="rtl">

## التشغيل

</div>

```bash
npm start        # http://localhost:3100
# لوحة الإدارة: http://localhost:3100/admin.html
```

<div dir="rtl">

مفيش أي اعتماديات خارجية، فـ`npm install` غير مطلوبة.

</div>

There are no external dependencies, so `npm install` is not needed.

## Tech stack

Node.js (no external deps), HTML/CSS/JavaScript, JSON storage

---

<div dir="rtl">

الملفات التنفيذية الجاهزة (APK / HTML مبني / ZIP) تُطلب من صاحب المشروع.

</div>
