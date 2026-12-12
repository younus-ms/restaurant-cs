'use strict';
// DEMO DATA ONLY. Every name, phone number and address below is invented.
const { hashPassword, randomPassword } = require('./util');

function seedData() {
  const ownerPw = process.env.ADMIN_PASSWORD || randomPassword();
  const passwords = { owner: ownerPw, restaurants: {} };

  const restaurants = [
    { id: 1, name: 'برجر ستيشن', slug: 'burger', desc: 'برجر وساندويتشات' },
    { id: 2, name: 'مشويات الفيروز', slug: 'grill', desc: 'مشويات وأطباق شرقية' },
    { id: 3, name: 'بيتزا ديلي', slug: 'pizza', desc: 'بيتزا ومكرونة' },
  ].map((r) => {
    const pw = process.env.RESTAURANT_PASSWORD || randomPassword();
    passwords.restaurants[r.slug] = pw;
    return Object.assign(r, { passwordHash: hashPassword(pw), active: true });
  });

  let mid = 0;
  const m = (restaurantId, category, name, price, ingredients, aliases) => ({
    id: ++mid, restaurantId, category, name, price, ingredients, aliases: aliases || [], available: true,
  });
  const menu = [
    m(1, 'برجر', 'تشيز برجر', 95, ['لحم بقري', 'جبنة شيدر', 'خس', 'طماطم', 'بصل', 'صوص خاص', 'عيش بريوش'], ['تشيز', 'برجر جبنة', 'برجر']),
    m(1, 'برجر', 'دبل برجر', 130, ['لحمتين بقري', 'جبنة شيدر', 'مخلل', 'بصل', 'صوص خاص', 'عيش بريوش'], ['دبل', 'برجر']),
    m(1, 'برجر', 'تشيكن برجر', 85, ['صدر دجاج مقرمش', 'خس', 'مايونيز', 'مخلل', 'عيش بريوش'], ['تشيكن', 'برجر فراخ', 'برجر']),
    m(1, 'جانبية', 'بطاطس', 35, ['بطاطس', 'ملح'], ['بطاطس مقلية']),
    m(1, 'مشروبات', 'بيبسي', 20, ['مشروب غازي'], ['بيبسي علبه']),
    m(2, 'مشويات', 'كباب نص كيلو', 280, ['لحم ضأن مفروم', 'بقدونس', 'بصل', 'بهارات', 'عيش', 'طحينة', 'سلطة'], ['كباب', 'كباب نص']),
    m(2, 'مشويات', 'كفتة نص كيلو', 240, ['لحم بقري مفروم', 'بقدونس', 'بصل', 'بهارات', 'عيش', 'طحينة', 'سلطة'], ['كفته', 'كفتة']),
    m(2, 'مشويات', 'فراخ مشوية', 150, ['فراخ', 'بهارات', 'ثوم', 'عيش', 'ثومية'], ['فرخه', 'فراخ', 'دجاج مشوي']),
    m(2, 'سلطات', 'سلطة بلدي', 30, ['خيار', 'طماطم', 'بصل', 'خس', 'عصير ليمون'], ['سلطه', 'سلطة']),
    m(2, 'مقبلات', 'حمص بالطحينة', 40, ['حمص', 'طحينة', 'ليمون', 'زيت زيتون'], ['حمص']),
    m(3, 'بيتزا', 'مارجريتا وسط', 120, ['عجينة', 'صلصة طماطم', 'جبنة موزاريلا', 'ريحان'], ['مارجريتا', 'بيتزا']),
    m(3, 'بيتزا', 'بيبروني وسط', 150, ['عجينة', 'صلصة طماطم', 'جبنة موزاريلا', 'بيبروني'], ['بيبروني', 'بيتزا']),
    m(3, 'بيتزا', 'سوبريم كبير', 210, ['عجينة', 'صلصة طماطم', 'جبنة موزاريلا', 'بيبروني', 'فلفل رومي', 'زيتون', 'مشروم', 'بصل'], ['سوبريم', 'بيتزا']),
    m(3, 'مكرونة', 'مكرونة ألفريدو', 110, ['مكرونة بنا', 'صوص كريمة', 'صدر دجاج', 'جبنة بارميزان', 'مشروم'], ['الفريدو', 'مكرونة']),
    m(3, 'مشروبات', 'عصير برتقال', 40, ['برتقال طازج'], ['برتقال']),
  ];

  const branches = [
    { id: 1, name: 'فرع المعادي', areas: ['المعادي', 'دجلة', 'زهراء المعادي'], fee: 25, etaMinutes: 40 },
    { id: 2, name: 'فرع مدينة نصر', areas: ['مدينة نصر', 'مصر الجديدة', 'التجمع'], fee: 30, etaMinutes: 45 },
    { id: 3, name: 'فرع الجيزة', areas: ['الدقي', 'المهندسين', 'الجيزة', 'الهرم'], fee: 25, etaMinutes: 40 },
  ];

  const now = Date.now();
  const customers = [
    { id: 1, phone: '01000000001', name: 'سامي حسن', addresses: [
      { id: 1, label: 'البيت', text: 'شارع 9، عمارة 12، الدور 3، شقة 7', area: 'المعادي', isDefault: true },
      { id: 2, label: 'الشغل', text: 'برج الأمل، شارع التحرير، الدور 5', area: 'الدقي', isDefault: false }], createdAt: now },
    { id: 2, phone: '01000000002', name: 'منى علي', addresses: [
      { id: 3, label: 'البيت', text: 'شارع مصطفى النحاس، عمارة 4، شقة 15', area: 'مدينة نصر', isDefault: true }], createdAt: now },
    { id: 3, phone: '01000000003', name: 'كريم محمود', addresses: [], createdAt: now },
  ];

  return {
    passwords,
    data: {
      meta: { seq: { customer: 3, address: 3, order: 1000, conversation: 0, menu: mid, restaurant: 3, branch: 3, feedback: 0 } },
      settings: {
        groupName: 'مطاعم الندى (تجريبي)',
        currency: 'ج.م',
        paymentMethods: ['كاش عند الاستلام', 'فيزا عند الاستلام'],
        retentionDays: 30,
        demoMode: true,
        ownerPasswordHash: hashPassword(ownerPw),
        llm: { enabled: false, mode: 'fallback', url: 'http://127.0.0.1:11434', model: 'qwen2.5:7b', timeoutMs: 20000 },
      },
      restaurants, branches, menu, customers, orders: [], conversations: [], feedback: [],
    },
  };
}
module.exports = { seedData };
