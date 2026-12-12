(function(){
  const $=id=>document.getElementById(id);
  let session=null,handoff=false,n=0;
  const R=MATAM.root;const U=u=>{u=u.replace(/^\/api\//,'');if(R.indexOf('?')>-1)u=u.replace('?','&');return R+u};const J=(u,o)=>fetch(U(u),o).then(r=>r.json().then(d=>({ok:r.ok,d})).catch(()=>({ok:false,d:{error:'خطأ'}})));
  const post=(u,b)=>J(u,{method:'POST',headers:{'content-type':'application/json'},body:JSON.stringify(b)});
  J('/api/chat/demo-phones').then(({d})=>{
    if(d.group){$('gname').textContent=d.group;$('ch').textContent=d.group}
    const s=$('demo'); s.innerHTML='<option value="">— رقم جديد (عميل غير مسجل) —</option>';
    (d.phones||[]).forEach(p=>{const o=document.createElement('option');o.value=p.phone;o.textContent=p.name+' ('+p.phone+')';s.appendChild(o)});
    s.onchange=()=>{$('phone').value=s.value};
  });
  function add(cls,t){const d=document.createElement('div');d.className='b '+cls;d.textContent=t;$('msgs').appendChild(d);$('msgs').scrollTop=1e9}
  function chips(list){const c=$('chips');c.innerHTML='';(list||[]).forEach(t=>{const b=document.createElement('button');b.type='button';b.className='chip';b.textContent=t;b.onclick=()=>send(t);c.appendChild(b)})}
  function show(rs){rs.forEach(r=>add('bot',r.text));chips(rs.length?rs[rs.length-1].chips:[])}
  $('go').onclick=async()=>{
    const {ok,d}=await post('/api/chat/start',{phone:$('phone').value});
    if(!ok){$('serr').textContent=d.error||'خطأ';return}
    session=d.session;$('start').hidden=true;$('chat').hidden=false;$('cp').textContent='محادثة تجريبية';show(d.replies);$('txt').focus();
  };
  async function send(t){
    t=(t||'').trim();if(!t||!session)return;add('user',t);$('txt').value='';chips([]);
    const {ok,d}=await post('/api/chat/message',{session,text:t});
    if(!ok){add('bot',d.error||'خطأ');return}
    show(d.replies);handoff=d.handoff;n=d.n;
  }
  $('form').onsubmit=e=>{e.preventDefault();send($('txt').value)};
  setInterval(async()=>{ if(!session||!handoff)return;
    const {ok,d}=await J('/api/chat/poll?session='+session+'&after='+n); if(ok){d.staff.forEach(t=>add('staff',t));n=d.n}
  },3000);
})();
