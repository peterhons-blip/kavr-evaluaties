<div class="tpd" data-preview-endpoint="{{ route($previewChooseRoute) }}" @if(!empty($previewSchoolId)) data-preview-school="{{ $previewSchoolId }}" @endif>
    <a class="top-action-btn tpd-trigger" href="{{ route($previewChooseRoute) }}" aria-expanded="false" aria-controls="tpd-panel">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10" cy="7" r="3"/><path d="M3 20v-2a7 7 0 0 1 11-5.7M17 15h5m-2.5-2.5v5"/></svg>
        Inloggen als <span aria-hidden="true">▾</span>
    </a>
    <section class="tpd-panel" id="tpd-panel" aria-label="Inloggen als leerkracht" hidden>
        <div class="tpd-heading"><strong>Inloggen als leerkracht</strong><button class="tpd-close" type="button" aria-label="Sluiten">×</button></div>
        <div class="tpd-school-area" hidden>
            <label for="tpd-school-search">Academie</label>
            <input id="tpd-school-search" type="search" placeholder="Zoek academie..." autocomplete="off">
            <div class="tpd-schools" aria-label="Academies"></div>
        </div>
        <div class="tpd-current" hidden></div>
        <div class="tpd-teacher-area" hidden>
            <label for="tpd-teacher-search">Leerkracht zoeken</label>
            <input id="tpd-teacher-search" type="search" placeholder="Naam of rol..." autocomplete="off">
        </div>
        <p class="tpd-note">Alleen-lezen voorbeeldmodus. Je blijft zelf aangemeld.</p>
        <div class="tpd-status" role="status" aria-live="polite"></div>
        <div class="tpd-teachers" aria-label="Leerkrachten"></div>
        <button type="button" class="tpd-retry" hidden>Opnieuw proberen</button>
    </section>
</div>
@once
@push('scripts')
<script>
(()=>{
    document.querySelectorAll('.tpd[data-preview-endpoint]').forEach(root=>{
        const trigger=root.querySelector('.tpd-trigger'),panel=root.querySelector('.tpd-panel'),status=root.querySelector('.tpd-status');
        const schoolArea=root.querySelector('.tpd-school-area'),schoolSearch=root.querySelector('#tpd-school-search'),schoolList=root.querySelector('.tpd-schools');
        const current=root.querySelector('.tpd-current'),teacherArea=root.querySelector('.tpd-teacher-area'),teacherSearch=root.querySelector('#tpd-teacher-search'),teacherList=root.querySelector('.tpd-teachers'),retry=root.querySelector('.tpd-retry');
        let data=null,selected=root.dataset.previewSchool||'',request=null,open=false;
        const norm=s=>String(s||'').normalize('NFD').replace(/\p{Diacritic}/gu,'').toLowerCase();
        const match=(value,query)=>norm(query).trim().split(/\s+/).every(term=>norm(value).includes(term));
        function position(){
            if(!open)return;
            const r=trigger.getBoundingClientRect(),width=panel.offsetWidth;
            panel.style.left=Math.max(12,Math.min(r.right-width,window.innerWidth-width-12))+'px';
            panel.style.top=Math.max(12,Math.min(r.bottom+8,window.innerHeight-100))+'px';
            panel.style.maxHeight=Math.max(80,window.innerHeight-panel.getBoundingClientRect().top-12)+'px';
        }
        function showTeachers(){
            teacherList.replaceChildren();
            if(!data||!data.school_id)return;
            const people=data.teachers.filter(p=>match(p.name+' '+p.role,teacherSearch.value));
            for(const p of people){
                const a=document.createElement('a'),name=document.createElement('strong'),role=document.createElement('small');
                a.className='tpd-person';a.href=p.url;name.textContent=p.name;role.textContent=p.role;a.append(name,role);teacherList.append(a);
            }
            status.textContent=people.length?people.length+' leerkrachten gevonden':'Geen leerkrachten gevonden.';
        }
        function showSchools(){
            schoolList.replaceChildren();
            for(const s of (data?.schools||[]).filter(s=>match(s.name,schoolSearch.value))){
                const b=document.createElement('button');b.type='button';b.className='tpd-school-option';b.textContent=s.name;
                b.addEventListener('click',()=>{selected=String(s.id);teacherSearch.value='';load();});
                schoolList.append(b);
            }
            if(!schoolList.children.length)status.textContent='Geen academies gevonden.';
            else status.textContent='';
        }
        function render(){
            const chosen=data.schools.find(s=>String(s.id)===String(data.school_id));
            schoolArea.hidden=!!chosen;current.hidden=!chosen;teacherArea.hidden=!chosen;teacherList.hidden=!chosen;
            if(chosen){
                current.replaceChildren();const name=document.createElement('span');name.textContent=chosen.name;current.append(name);
                if(data.schools.length>1){
                    const change=document.createElement('button');change.type='button';change.className='tpd-change';change.textContent='Wijzigen';
                    change.addEventListener('click',()=>{selected='';schoolSearch.value='';teacherSearch.value='';data={...data,school_id:null,teachers:[]};render();});current.append(change);
                }
                showTeachers();teacherSearch.focus();
            }else{showSchools();schoolSearch.focus();}
            position();
        }
        async function load(){
            request?.abort();const controller=new AbortController();request=controller;
            schoolArea.hidden=true;current.hidden=true;teacherArea.hidden=true;teacherList.hidden=true;retry.hidden=true;status.textContent='Laden...';
            try{
                const url=new URL(root.dataset.previewEndpoint,location.origin);if(selected)url.searchParams.set('school_id',selected);
                const res=await fetch(url,{headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store',signal:controller.signal});
                if(!res.ok||!res.headers.get('content-type')?.includes('application/json'))throw Error('load');
                const result=await res.json();if(!open||request!==controller)return;
                data=result;selected=String(data.school_id||'');render();
            }catch(e){if(e.name!=='AbortError'&&open&&request===controller){status.textContent='De lijst kon niet geladen worden. Controleer je toegang of probeer opnieuw.';retry.hidden=false;position();}}
        }
        function close(restore=false){if(!open)return;open=false;request?.abort();panel.hidden=true;trigger.setAttribute('aria-expanded','false');if(restore)trigger.focus();}
        trigger.addEventListener('click',e=>{e.preventDefault();if(open){close(true);return;}open=true;panel.hidden=false;trigger.setAttribute('aria-expanded','true');position();load();});
        root.querySelector('.tpd-close').addEventListener('click',()=>close(true));
        retry.addEventListener('click',load);schoolSearch.addEventListener('input',showSchools);teacherSearch.addEventListener('input',showTeachers);
        document.addEventListener('click',e=>{if(open&&!root.contains(e.target))close();});
        document.addEventListener('keydown',e=>{if(open&&e.key==='Escape'){e.preventDefault();close(true);}});
        window.addEventListener('resize',position);window.addEventListener('scroll',position,true);
    });
})();
</script>
@endpush
@endonce
