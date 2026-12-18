(() => {
    const api = window.adminAcademicApi;
    if (!api) return;
    const headers = {'Content-Type':'application/json','X-CSRF-TOKEN':window.adminCsrf,Accept:'application/json'};
    const esc = (value) => { const node=document.createElement('span'); node.textContent=value??''; return node.innerHTML.replace(/"/g, '&quot;'); };
    const status = (message,error=false) => { taAccessStatus.textContent=message;taAccessStatus.style.color=error?'var(--color-danger-text)':''; };
    async function request(url,options={}){const response=await fetch(url,{headers,...options});const data=response.status===204?null:await response.json();if(!response.ok)throw new Error(data?.message||'The request could not be completed.');return data;}
    function confirmAccessChange({title,copy,impact,confirmLabel}){
        return new Promise(resolve=>{
            const dialog=document.querySelector('#taAccessConfirm'),overlay=document.querySelector('#taAccessConfirmOverlay'),accept=document.querySelector('#taAccessConfirmAccept'),cancel=document.querySelector('#taAccessConfirmCancel');
            taAccessConfirmTitle.textContent=title;taAccessConfirmCopy.textContent=copy;taAccessConfirmImpact.textContent=impact;accept.textContent=confirmLabel;
            const finish=value=>{dialog.hidden=true;overlay.hidden=true;document.removeEventListener('keydown',onKey);resolve(value);};
            const onKey=event=>{if(event.key==='Escape')finish(false);};
            accept.onclick=()=>finish(true);cancel.onclick=overlay.onclick=()=>finish(false);document.addEventListener('keydown',onKey);
            dialog.hidden=false;overlay.hidden=false;accept.focus();
        });
    }
    async function render(){
        try{
            const [academic,projectPage,audit,userPage]=await Promise.all([request(api.academic),adminLoadAll(api.projects),request(api.audit),adminLoadAll(api.users)]);
            setupTaPicker(userPage.filter(user=>user.role==='TA'));
            const projects=projectPage;
            const offerings=academic.semesters.flatMap(semester=>semester.offerings.map(offering=>({...offering,semester_name:semester.name})));
            courseTaAssignments.innerHTML=offerings.length?offerings.map(offering=>`<article class="ta-access-row"><header><strong>${esc(offering.course.code)} · ${esc(offering.semester_name)}</strong><span>${offering.enrollment_count}/${offering.capacity}</span></header><p>${esc(offering.professors.map(item=>item.name).join(', ')||'No professor')} · Projects: ${offering.course.projects_count??0} of ${offering.project_allowance} allowed</p>${offering.teaching_assistants.length?offering.teaching_assistants.map(ta=>`<div class="ta-access-actions"><span>${esc(ta.name)}</span>${ta.pivot.revoked_at?'<span class="badge danger">Revoked</span>':`<button class="revoke" data-remove-course-ta="${offering.id}" data-ta="${ta.id}" data-name="${esc(ta.name)}">Remove TA</button>`}</div>`).join(''):'<small>No teaching assistants assigned.</small>'}</article>`).join(''):'<p>No semester course assignments.</p>';
            const permissions=projects.flatMap(project=>project.teaching_assistants.map(ta=>({project,ta,pivot:ta.pivot})));
            taAccessCount.textContent=`${permissions.filter(item=>!item.pivot.revoked_at).length} active`;
            projectTaPermissions.innerHTML=permissions.length?permissions.map(item=>`<article class="ta-access-row"><header><strong>${esc(item.ta.name)}</strong>${item.pivot.revoked_at?'<span class="badge danger">Revoked</span>':'<span class="badge success">Active</span>'}</header><p>${esc(item.project.course?.code||'No course')} · ${esc(item.project.title)} · ${esc(item.project.professor?.name||'No professor')}</p><div class="ta-access-actions"><select class="control" data-permission-project="${item.project.id}" data-ta="${item.ta.id}" ${item.pivot.revoked_at?'disabled':''}><option value="comment_only" ${item.pivot.permission==='comment_only'?'selected':''}>Comment-only</option><option value="full_review" ${item.pivot.permission==='full_review'?'selected':''}>Full-review</option></select>${item.pivot.revoked_at?'':`<button class="revoke" data-revoke-project="${item.project.id}" data-ta="${item.ta.id}" data-name="${esc(item.ta.name)}">Revoke access</button>`}</div></article>`).join(''):'<p>No project-level TA permissions.</p>';
            projectTaPermissions.querySelectorAll('select.control').forEach(select=>window.enhanceAdminSelect?.(select));
            courseTaAssignments.querySelectorAll('[data-remove-course-ta]').forEach(button=>button.onclick=async()=>{if(!await confirmAccessChange({title:`Remove ${button.dataset.name}?`,copy:'This teaching assistant will be removed from the course.',impact:'All related project access will be revoked immediately. Historical audit records will remain.',confirmLabel:'Remove TA'}))return;try{await request(`${api.offeringBase}/${button.dataset.removeCourseTa}/teaching-assistants/${button.dataset.ta}`,{method:'DELETE'});status('TA removed and related project permissions revoked.');render();}catch(error){status(error.message,true);}});
            projectTaPermissions.querySelectorAll('[data-permission-project]').forEach(select=>select.onchange=async()=>{if(!await window.dashboardConfirm({title:'Change project permission?',message:`The teaching assistant will receive ${select.options[select.selectedIndex].text} access immediately. Final grading remains professor-only.`,confirmLabel:'Change permission'})){render();return;}try{await request(`${api.projectBase}/${select.dataset.permissionProject}/teaching-assistants`,{method:'POST',body:JSON.stringify({ta_id:Number(select.dataset.ta),permission:select.value})});status('TA permission updated.');render();}catch(error){status(error.message,true);}});
            projectTaPermissions.querySelectorAll('[data-revoke-project]').forEach(button=>button.onclick=async()=>{if(!await confirmAccessChange({title:`Revoke ${button.dataset.name}'s access?`,copy:'This teaching assistant will no longer be able to open or work on this project.',impact:'Existing review history is preserved, but tasks, reviews, and issue reporting for this project become unavailable.',confirmLabel:'Revoke access'}))return;try{await request(`${api.projectBase}/${button.dataset.revokeProject}/teaching-assistants/${button.dataset.ta}`,{method:'DELETE'});status('Project access revoked.');render();}catch(error){status(error.message,true);}});
            const history=audit.filter(item=>/ta_|ta\.|permission|course\.ta/i.test(item.action)).slice(0,8);
            taPermissionHistory.innerHTML=history.length?history.map(item=>`<div class="permission-history-row"><span><strong>${esc(item.action.replaceAll('.',' '))}</strong><br><small>${esc(item.actor)} · ${esc(item.target)}</small></span><time>${esc(item.display)}</time></div>`).join(''):'<p>No permission changes recorded.</p>';
        }catch(error){courseTaAssignments.innerHTML=projectTaPermissions.innerHTML=`<p class="error">${esc(error.message)}</p>`;}
    }
    function setupTaPicker(tas){
        const select=document.querySelector('#catalogTas');
        if(!select)return;
        const selected=new Set([...select.selectedOptions].map(option=>option.value));
        select.innerHTML=tas.map(ta=>`<option value="${esc(ta.name)}" data-id="${ta.id}" ${selected.has(ta.name)?'selected':''}>${esc(ta.name)}</option>`).join('');
        let picker=document.querySelector('#catalogTaPicker');
        if(!picker){picker=document.createElement('div');picker.id='catalogTaPicker';picker.className='catalog-ta-picker';select.hidden=true;select.before(picker);}
        const refresh=()=>{const chosen=[...select.selectedOptions];picker.querySelector('[data-ta-summary]').textContent=chosen.length?`${chosen.length} teaching assistant${chosen.length===1?'':'s'} selected`:'Choose teaching assistants';picker.querySelector('[data-ta-chips]').innerHTML=chosen.map(option=>`<button type="button" data-remove-ta="${esc(option.value)}">${esc(option.value)} ×</button>`).join('');picker.querySelectorAll('[data-ta-check]').forEach(box=>box.checked=chosen.some(option=>option.value===box.value));picker.querySelectorAll('[data-remove-ta]').forEach(button=>button.onclick=()=>{const option=[...select.options].find(item=>item.value===button.dataset.removeTa);if(option)option.selected=false;refresh();});};
        picker.innerHTML=`<button type="button" class="control professor-trigger" data-ta-trigger><span data-ta-summary>Choose teaching assistants</span><span>⌄</span></button><div class="professor-popover" data-ta-popover hidden><input class="control" type="search" placeholder="Search teaching assistants…" data-ta-search><div class="professor-options">${tas.map(ta=>`<label><input type="checkbox" data-ta-check value="${esc(ta.name)}"><span>${esc(ta.name)}</span></label>`).join('')}</div></div><div class="professor-chips" data-ta-chips></div>`;
        picker.querySelector('[data-ta-trigger]').onclick=()=>{const popover=picker.querySelector('[data-ta-popover]');popover.hidden=!popover.hidden;if(!popover.hidden)picker.querySelector('[data-ta-search]').focus();};
        picker.querySelector('[data-ta-search]').oninput=event=>picker.querySelectorAll('.professor-options label').forEach(label=>label.hidden=!label.textContent.toLowerCase().includes(event.target.value.toLowerCase()));
        picker.querySelectorAll('[data-ta-check]').forEach(box=>box.onchange=()=>{const option=[...select.options].find(item=>item.value===box.value);if(option)option.selected=box.checked;refresh();});
        window.refreshCatalogTaPicker=refresh;refresh();
    }
    render();
})();
