(function(){
'use strict';
const app=document.getElementById('matam-app');
let me=null,tab=null,selR=null,restaurants=[];
const ST={new:'جديد',preparing:'قيد التحضير',out:'خرج للتوصيل',delivered:'تم التسليم',cancelled:'ملغي'};
function h(tag,attrs,...kids){const e=document.createElement(tag);
  for(const[k,v]of Object.entries(attrs||{})){if(k==='on')for(const[ev,f]of Object.entries(v))e.addEventListener(ev,f);else if(k==='class')e.className=v;else if(v!==false&&v!=null)e.setAttribute(k,v===true?'':v)}
  kids.flat().forEach(c=>{if(c==null||c===false)return;e.appendChild(typeof c==='string'||typeof c==='number'?document.createTextNode(c):c)});return e}
const U=u=>{u=u.replace(/^\/api\//,'');if(MATAM.root.indexOf('?')>-1)u=u.replace('?','&');return MATAM.root+u};
async function api(u,m,b){const hd={'X-WP-Nonce':MATAM.nonce};if(b||(m&&m!=='GET'))hd['content-type']='application/json';
  const r=await fetch(U(u),{method:m||'GET',credentials:'same-origin',headers:hd,body:b?JSON.stringify(b):(m&&m!=='GET'?'{}':undefined)});
  const d=await r.json().catch(()=>({}));if(!r.ok)throw new Error(d.error||d.message||'خطأ');return d}
const fmt=t=>new Date(t).toLocaleString('ar-EG');
const money=n=>(Math.round(n*100)/100)+' ج.م';
function toast(t,bad){const d=h('div',{class:bad?'err':'ok',style:'position:fixed;bottom:16px;inset-inline-start:16px;background:#fff;border:1px solid #e7e5e4;padding:8px 14px;border-radius:10px;box-shadow:0 2px 10px #0002;z-index:9'},t);document.body.appendChild(d);setTimeout(()=>d.remove(),3500)}
const guard=f=>async(...a)=>{try{await f(...a)}catch(e){if(e.message!=='auth')toast(e.message,true)}};

async function render(){
  app.innerHTML='';
  if(!me){try{me=await api('/api/me')}catch(e){app.append(h('p',{class:'err',style:'padding:20px'},'هذا الحساب ليس له صلاحية لوحة المطاعم.'));return}}
  const tabs=me.role==='owner'?[['dash','نظرة عامة'],['flow','مراحل خدمة العملاء (RPA)'],['rest','المطاعم'],['menu','القوائم'],['orders','الطلبات'],['fb','الشكاوى والاقتراحات'],['cust','العملاء'],['conv','المحادثات'],['branch','الفروع'],['set','الإعدادات']]:[['menu','القائمة والمكونات'],['orders','الطلبات'],['fb','الشكاوى والاقتراحات'],['acct','الحساب']];
  if(!tab||!tabs.find(t=>t[0]===tab))tab=tabs[0][0];
  app.append(h('div',{class:'top'},h('b',{},me.role==='owner'?me.group:(me.restaurant.name+' — لوحة المطعم')),h('span',{class:'sp'}),
    MATAM.chat?h('a',{class:'btn alt sm',href:MATAM.chat,target:'_blank',style:'text-decoration:none'},'صفحة المحادثة'):null));
  if(me.role==='owner'&&MATAM.first&&MATAM.first.length&&!sessionStorage.getItem('matamFirstSeen')){
    app.append(h('div',{class:'card',style:'margin:12px 20px;border-color:#c2410c'},h('b',{},'بيانات دخول المطاعم التجريبية (تظهر هنا مرة واحدة في هذا المتصفح، احفظها ثم غيّرها):'),
      h('table',{},MATAM.first.map(x=>h('tr',{},h('td',{},x.name),h('td',{dir:'ltr'},x.login),h('td',{dir:'ltr'},x.password)))),
      h('div',{class:'row'},h('button',{class:'btn sm',on:{click:guard(async()=>{sessionStorage.setItem('matamFirstSeen','1');render()})}},'حفظتها، أخفِ هذا'))))}
  app.append(h('div',{class:'tabs'},tabs.map(([k,l])=>h('button',{class:'tab'+(k===tab?' on':''),on:{click:()=>{tab=k;render()}}},l))));
  const main=h('div',{class:'main'});app.append(main);
  try{await views[tab](main)}catch(e){main.append(h('p',{class:'err'},e.message))}
}

const views={};
views.dash=async m=>{const s=await api('/api/stats');
  m.append(h('div',{class:'grid'},[['طلبات اليوم',s.ordersToday],['مبيعات اليوم',money(s.revenueToday)],['طلبات مفتوحة',s.openOrders],['العملاء',s.customers],['محادثات بانتظار موظف',s.handoffs],['شكاوى/اقتراحات مفتوحة',s.openFeedback]].map(([l,v])=>h('div',{class:'stat'},h('b',{},v),l))))};

// ---- menu (per restaurant)
views.menu=async m=>{
  let rid=me.role==='restaurant'?me.restaurant.id:selR;
  if(me.role==='owner'){
    restaurants=(await api('/api/restaurants')).restaurants;
    if(!rid||!restaurants.find(r=>r.id===rid))rid=selR=restaurants[0]&&restaurants[0].id;
    m.append(h('div',{class:'row'},'المطعم: ',h('select',{on:{change:e=>{selR=+e.target.value;render()}}},restaurants.map(r=>h('option',{value:r.id,selected:r.id===rid},r.name)))));
  }
  const {menu}=await api('/api/menu'+(me.role==='owner'?'?restaurantId='+rid:''));
  m.append(h('div',{class:'row'},h('button',{class:'btn',on:{click:()=>itemDialog(null,rid)}},'+ إضافة صنف')),
    h('p',{class:'note'},'عدّل السعر والمكونات من هنا. البوت يقرأ القائمة مباشرة، فالتغيير يسري في المحادثة التالية.'));
  const t=h('table',{},h('thead',{},h('tr',{},['الصنف','القسم','السعر','المكونات','الحالة',''].map(x=>h('th',{},x)))));
  const tb=h('tbody');menu.forEach(it=>tb.append(h('tr',{class:it.available?'':'off'},
    h('td',{},it.name),h('td',{},it.category),h('td',{},money(it.price)),h('td',{},it.ingredients.join('، ')),
    h('td',{},it.available?'متاح':'غير متاح'),
    h('td',{},h('button',{class:'btn sm',on:{click:()=>itemDialog(it,rid)}},'تعديل'),' ',
      h('button',{class:'btn alt sm',on:{click:guard(async()=>{await api('/api/menu/'+it.id,'PUT',{available:!it.available});render()})}},it.available?'إيقاف':'تفعيل'),' ',
      h('button',{class:'btn red sm',on:{click:guard(async()=>{if(confirm('حذف '+it.name+'؟')){await api('/api/menu/'+it.id,'DELETE');render()}})}},'حذف')))));
  t.append(tb);m.append(t);
};
function itemDialog(it,rid){
  const f={name:h('input',{value:it?it.name:'',style:'width:100%'}),cat:h('input',{value:it?it.category:'',style:'width:100%'}),price:h('input',{type:'number',min:0,step:'0.5',value:it?it.price:''}),
    ing:h('textarea',{rows:4},it?it.ingredients.join('\n'):''),al:h('textarea',{rows:2},it?it.aliases.join('\n'):''),av:h('input',{type:'checkbox',checked:it?it.available:true})};
  const d=h('dialog',{},h('h3',{},it?'تعديل صنف':'صنف جديد'),
    h('label',{},'الاسم'),f.name,h('label',{},'القسم (برجر، مشويات…)'),f.cat,h('label',{},'السعر (ج.م)'),f.price,
    h('label',{},'المكونات (سطر لكل مكون)'),f.ing,h('label',{},'أسماء بديلة يكتبها العملاء (اختياري، سطر لكل اسم)'),f.al,
    h('div',{class:'row'},f.av,'متاح للطلب'),
    h('div',{class:'row'},h('button',{class:'btn',on:{click:guard(async()=>{
      const b={name:f.name.value,category:f.cat.value,price:f.price.value,ingredients:f.ing.value,aliases:f.al.value,available:f.av.checked,restaurantId:rid};
      if(it)await api('/api/menu/'+it.id,'PUT',b);else await api('/api/menu','POST',b);d.close();d.remove();render()})}},'حفظ'),
      h('button',{class:'btn alt',on:{click:()=>{d.close();d.remove()}}},'إلغاء')));
  document.body.append(d);d.showModal();
}

// ---- orders
views.orders=async m=>{const {orders}=await api('/api/orders');
  m.append(h('p',{class:'note'},me.role==='restaurant'?'رقم العميل مخفي جزئيًا لحماية الخصوصية. العنوان واسم العميل ظاهران للتوصيل.':''));
  if(!orders.length)return m.append(h('p',{},'لا توجد طلبات بعد. جرّب المحادثة من الصفحة الرئيسية.'));
  const t=h('table',{},h('thead',{},h('tr',{},['#','المطعم','العميل','الأصناف','الإجمالي','العنوان','الحالة'].map(x=>h('th',{},x)))));
  const tb=h('tbody');orders.forEach(o=>tb.append(h('tr',{},h('td',{},o.no,h('div',{class:'note'},fmt(o.createdAt))),h('td',{},o.restaurantName),
    h('td',{},o.name,h('div',{class:'note',dir:'ltr'},o.phone)),
    h('td',{},o.items.map(i=>h('div',{},i.qty+' × '+i.name+(i.notes&&i.notes.length?' ('+i.notes.join('، ')+')':'')))),
    h('td',{},money(o.total),h('div',{class:'note'},o.payment)),h('td',{},o.address.text,h('div',{class:'note'},o.address.area+(o.addressSource==='new'?' (عنوان جديد لهذا الطلب)':''))),
    h('td',{},h('select',{on:{change:guard(async e=>{await api('/api/orders/'+o.no,'PATCH',{status:e.target.value});toast('تم التحديث')})}},Object.entries(ST).map(([k,l])=>h('option',{value:k,selected:o.status===k},l)))))));
  t.append(tb);m.append(t);
};

views.acct=async m=>{
  const a=h('input',{type:'password'}),b=h('input',{type:'password'});
  m.append(h('div',{class:'card'},h('h3',{},'تغيير كلمة المرور'),h('label',{},'الحالية'),a,h('label',{},'الجديدة (8 أحرف على الأقل)'),b,
    h('div',{class:'row'},h('button',{class:'btn',on:{click:guard(async()=>{await api('/api/restaurant','PUT',{oldPassword:a.value,newPassword:b.value});a.value=b.value='';toast('تم تغيير كلمة المرور')})}},'حفظ'))));
};

// ---- complaints, suggestions, handoffs
const FT={complaint:'شكوى',suggestion:'اقتراح',handoff:'طلب موظف'},FS={open:'مفتوح',in_progress:'قيد المتابعة',resolved:'تم الحل'};
views.fb=async m=>{const {feedback}=await api('/api/feedback');
  m.append(h('p',{class:'note'},me.role==='owner'?'طلبات «كلمني موظف» تظهر هنا وفي تبويب المحادثات حيث يرد الموظف مباشرة للعميل.':'تظهر هنا الشكاوى والاقتراحات المتعلقة بطلبات مطعمك فقط.'));
  if(!feedback.length)return m.append(h('p',{},'لا توجد شكاوى أو اقتراحات.'));
  const t=h('table',{},h('thead',{},h('tr',{},['#','النوع','العميل','الطلب','النص','الحالة'].map(x=>h('th',{},x)))));
  const tb=h('tbody');feedback.forEach(f=>tb.append(h('tr',{},h('td',{},'F'+f.id,h('div',{class:'note'},fmt(f.createdAt))),h('td',{},h('span',{class:'tag'},FT[f.type]||f.type)),h('td',{dir:'ltr'},f.phone),h('td',{},f.orderNo?'#'+f.orderNo:'-'),h('td',{},f.text),
    h('td',{},h('select',{on:{change:guard(async e=>{await api('/api/feedback/'+f.id,'PATCH',{status:e.target.value});toast('تم التحديث')})}},Object.entries(FS).map(([k,l])=>h('option',{value:k,selected:f.status===k},l)))))));
  t.append(tb);m.append(t);
};

// ---- owner: restaurants
views.rest=async m=>{
  restaurants=(await api('/api/restaurants')).restaurants;
  const nm=h('input',{placeholder:'اسم مطعم جديد'});
  m.append(h('div',{class:'card'},h('div',{class:'row'},nm,h('button',{class:'btn',on:{click:guard(async()=>{const r=await api('/api/restaurants','POST',{name:nm.value});alert('حساب '+r.restaurant.name+'\nاسم الدخول: '+r.login+'\nكلمة المرور: '+r.password+'\n\n'+r.note);render()})}},'إضافة مطعم')),
    h('p',{class:'note'},'كل مطعم له حساب ووردبريس خاص (دور «مطعم») ولوحة تحكم لا ترى إلا قائمته وطلباته.')));
  const t=h('table',{},h('thead',{},h('tr',{},['المطعم','اسم الدخول','الحالة',''].map(x=>h('th',{},x)))));
  const tb=h('tbody');restaurants.forEach(r=>tb.append(h('tr',{class:r.active?'':'off'},h('td',{},r.name),h('td',{dir:'ltr'},r.login||'-'),h('td',{},r.active?'نشط':'موقوف'),
    h('td',{},h('button',{class:'btn sm',on:{click:guard(async()=>{const x=prompt('الاسم',r.name);if(x){await api('/api/restaurants/'+r.id,'PUT',{name:x});render()}})}},'تعديل الاسم'),' ',
    h('button',{class:'btn alt sm',on:{click:guard(async()=>{await api('/api/restaurants/'+r.id,'PUT',{active:!r.active});render()})}},r.active?'إيقاف':'تفعيل'),' ',
    h('button',{class:'btn alt sm',on:{click:guard(async()=>{if(confirm('إنشاء كلمة مرور جديدة لـ '+r.name+'؟')){const x=await api('/api/restaurants/'+r.id+'/reset-password','POST');alert('اسم الدخول: '+x.login+'\nكلمة المرور الجديدة:\n'+x.password)}})}},'كلمة مرور جديدة')))));
  t.append(tb);m.append(t);
};

// ---- owner: customers
views.cust=async m=>{const {customers}=await api('/api/customers');
  m.append(h('div',{class:'row'},h('button',{class:'btn',on:{click:()=>custDialog(null)}},'+ عميل جديد')));
  const t=h('table',{},h('thead',{},h('tr',{},['الاسم','الموبايل','العناوين',''].map(x=>h('th',{},x)))));
  const tb=h('tbody');customers.forEach(c=>tb.append(h('tr',{},h('td',{},c.name),h('td',{dir:'ltr'},c.phone),
    h('td',{},c.addresses.map(a=>h('div',{},(a.label?a.label+': ':'')+a.text+' — '+a.area+(a.isDefault?' ⭐':'')))),
    h('td',{},h('button',{class:'btn sm',on:{click:()=>custDialog(c)}},'تعديل'),' ',
    h('button',{class:'btn alt sm',on:{click:guard(async()=>{const d=await api('/api/customers/'+c.id+'/export');const a=h('a',{href:URL.createObjectURL(new Blob([JSON.stringify(d,null,1)],{type:'application/json'})),download:'customer-'+c.id+'.json'});a.click()})}},'تصدير'),' ',
    h('button',{class:'btn red sm',on:{click:guard(async()=>{if(confirm('حذف العميل وكل محادثاته وإخفاء بياناته من الطلبات؟')){await api('/api/customers/'+c.id,'DELETE');render()}})}},'حذف نهائي')))));
  t.append(tb);m.append(t);
};
function custDialog(c){
  const name=h('input',{value:c?c.name:''}),phone=h('input',{value:c?c.phone:'',dir:'ltr'});
  const list=h('div');let addrs=c?JSON.parse(JSON.stringify(c.addresses)):[];
  const draw=()=>{list.innerHTML='';addrs.forEach((a,i)=>{
    const lb=h('input',{value:a.label,placeholder:'التسمية',style:'width:80px'}),tx=h('input',{value:a.text,placeholder:'العنوان',style:'width:100%'}),ar=h('input',{value:a.area,placeholder:'المنطقة',style:'width:110px'});
    const df=h('input',{type:'checkbox',checked:a.isDefault});
    lb.oninput=()=>a.label=lb.value;tx.oninput=()=>a.text=tx.value;ar.oninput=()=>a.area=ar.value;df.onchange=()=>{addrs.forEach(x=>x.isDefault=false);a.isDefault=df.checked;draw()};
    list.append(h('div',{class:'card',style:'padding:8px'},h('div',{class:'row'},lb,ar,df,'أساسي',h('button',{class:'btn red sm',on:{click:()=>{addrs.splice(i,1);draw()}}},'حذف')),tx))})};
  draw();
  const d=h('dialog',{},h('h3',{},c?'تعديل عميل':'عميل جديد'),h('label',{},'الاسم'),name,h('label',{},'الموبايل'),phone,h('label',{},'العناوين'),list,
    h('button',{class:'btn alt sm',on:{click:()=>{addrs.push({label:'',text:'',area:'',isDefault:!addrs.length});draw()}}},'+ عنوان'),
    h('div',{class:'row'},h('button',{class:'btn',on:{click:guard(async()=>{const b={name:name.value,phone:phone.value,addresses:addrs};
      if(c)await api('/api/customers/'+c.id,'PUT',b);else await api('/api/customers','POST',b);d.close();d.remove();render()})}},'حفظ'),
      h('button',{class:'btn alt',on:{click:()=>{d.close();d.remove()}}},'إلغاء')));
  document.body.append(d);d.showModal();
}

// ---- owner: conversations
views.conv=async m=>{const {conversations}=await api('/api/conversations');
  m.append(h('p',{class:'note'},'المحادثات تُحذف تلقائيًا بعد المدة المحددة في الإعدادات. المحادثات المحوّلة لموظف تظهر بعلامة.'));
  const t=h('table',{},h('thead',{},h('tr',{},['الموبايل','آخر رسالة','التحديث',''].map(x=>h('th',{},x)))));
  const tb=h('tbody');conversations.forEach(c=>tb.append(h('tr',{},h('td',{dir:'ltr'},c.phone,c.handoff?h('span',{class:'tag'},'بانتظار موظف'):null),h('td',{},c.last.slice(0,80)),h('td',{},fmt(c.updatedAt)),
    h('td',{},h('button',{class:'btn sm',on:{click:guard(()=>convDialog(c.id))}},'فتح')))));
  t.append(tb);m.append(t);
};
async function convDialog(id){const {conversation:c}=await api('/api/conversations/'+id);
  const box=h('div',{style:'max-height:300px;overflow:auto'},c.messages.map(x=>h('div',{class:'b '+(x.role==='user'?'user':x.role==='staff'?'staff':'bot'),style:'max-width:100%'},x.text)));
  const rep=h('input',{placeholder:'رد الموظف…',style:'width:100%'});
  const d=h('dialog',{},h('h3',{},'محادثة '+c.phone),box,h('div',{class:'row'},rep),
    h('div',{class:'row'},h('button',{class:'btn',on:{click:guard(async()=>{if(rep.value){await api('/api/conversations/'+id+'/reply','POST',{text:rep.value});d.close();d.remove();convDialog(id)}})}},'إرسال رد'),
    h('button',{class:'btn red',on:{click:guard(async()=>{await api('/api/conversations/'+id,'DELETE');d.close();d.remove();render()})}},'حذف المحادثة'),
    h('button',{class:'btn alt',on:{click:()=>{d.close();d.remove()}}},'إغلاق')));
  document.body.append(d);d.showModal();
}

// ---- owner: branches
views.branch=async m=>{let {branches}=await api('/api/branches');
  m.append(h('p',{class:'note'},'الفرع يُحدَّد تلقائيًا من منطقة عنوان التوصيل. اكتب المناطق مفصولة بفاصلة.'));
  const rows=h('div');
  const draw=()=>{rows.innerHTML='';branches.forEach((b,i)=>{const n=h('input',{value:b.name}),a=h('input',{value:b.areas.join('، '),style:'width:260px'}),f=h('input',{type:'number',value:b.fee,style:'width:70px'}),e=h('input',{type:'number',value:b.etaMinutes,style:'width:70px'});
    n.oninput=()=>b.name=n.value;a.oninput=()=>b.areas=a.value;f.oninput=()=>b.fee=f.value;e.oninput=()=>b.etaMinutes=e.value;
    rows.append(h('div',{class:'card'},h('div',{class:'row'},n,a,'التوصيل',f,'دقيقة',e,h('button',{class:'btn red sm',on:{click:()=>{branches.splice(i,1);draw()}}},'حذف'))))})};
  draw();m.append(rows,h('div',{class:'row'},h('button',{class:'btn alt',on:{click:()=>{branches.push({name:'فرع جديد',areas:[],fee:25,etaMinutes:40});draw()}}},'+ فرع'),
    h('button',{class:'btn',on:{click:guard(async()=>{await api('/api/branches','PUT',{branches});toast('تم الحفظ');render()})}},'حفظ الفروع')));
};

// ---- owner: settings
views.set=async m=>{const s=await api('/api/settings');const L=s.llm;
  const g=h('input',{value:s.groupName,style:'width:260px'}),pm=h('input',{value:s.paymentMethods.join('، '),style:'width:300px'}),ret=h('input',{type:'number',value:s.retentionDays,style:'width:80px'}),demo=h('input',{type:'checkbox',checked:s.demoMode});
  const le=h('input',{type:'checkbox',checked:L.enabled}),lm=h('select',{},h('option',{value:'fallback',selected:L.mode==='fallback'},'احتياطي (النموذج يساعد فقط لما البوت ما يفهمش)'),h('option',{value:'first',selected:L.mode==='first'},'أولًا (النموذج يفهم كل رسالة)')),lu=h('input',{value:L.url,dir:'ltr',style:'width:260px'}),lmo=h('input',{value:L.model,dir:'ltr'}),lk=h('input',{type:'password',placeholder:L.hasKey?'(محفوظ)':'',dir:'ltr'}),wh=h('input',{value:s.webhookHosts||'',dir:'ltr',style:'width:300px',placeholder:'hooks.example.com'}),ne=h('input',{value:s.notifyEmail||'',dir:'ltr',style:'width:260px'});
  const res=h('div',{class:'note'});
  m.append(h('div',{class:'card'},h('h3',{},'عام'),h('label',{},'اسم المجموعة'),g,h('label',{},'طرق الدفع (مفصولة بفاصلة)'),pm,h('label',{},'مدة الاحتفاظ بالمحادثات بالأيام (0 = بدون حذف تلقائي)'),ret,
    h('div',{class:'row'},demo,'وضع التجربة: يسمح باختيار رقم العميل في صفحة المحادثة. أوقفه في التشغيل الحقيقي.')),
    h('div',{class:'card'},h('h3',{},'النموذج اللغوي المفتوح المصدر (Ollama / LiteLLM / llama.cpp)'),h('div',{class:'row'},le,'تفعيل'),h('label',{},'الوضع'),lm,h('label',{},'عنوان Ollama'),lu,h('label',{},'اسم النموذج'),lmo,h('label',{},'مفتاح API (اختياري)'),lk,
      h('div',{class:'row'},h('button',{class:'btn alt',on:{click:guard(async()=>{res.textContent='جاري الفحص…';const r=await api('/api/llm/test','POST');res.textContent=r.ok?'متصل ✅ رد النموذج: '+r.sample:'غير متصل ❌ '+r.error})}},'اختبار الاتصال')),res,
      h('p',{class:'note'},'النموذج يفهم الرسالة فقط. الأسعار والعناوين والإجماليات تأتي دائمًا من قاعدة البيانات.')),
    h('div',{class:'card'},h('h3',{},'الأتمتة (RPA)'),h('label',{},'مضيفون مسموح لعقدة HTTP بالاتصال بهم (مفصولة بفاصلة، فارغ = ممنوع)'),wh,h('label',{},'بريد تنبيهات الإدارة (لعقدة البريد)'),ne),h('div',{class:'row'},h('button',{class:'btn',on:{click:guard(async()=>{await api('/api/settings','PUT',{groupName:g.value,paymentMethods:pm.value,retentionDays:ret.value,demoMode:demo.checked,llm:{enabled:le.checked,mode:lm.value,url:lu.value,model:lmo.value,apiKey:lk.value},webhookHosts:wh.value,notifyEmail:ne.value});toast('تم الحفظ')})}},'حفظ الإعدادات')));
};

views.flow=async m=>window.MatamFlow.mount(m,api,h,toast,guard);

render();
})();
