// Every row comes from the audit log in the database. Nothing here can change it.
let records = [];
let active="all", visible=[], search="", range=30;
const reference=new Date();
const age=(stamp)=>{const parsed=new Date(stamp.replace(" ","T"));return Number.isNaN(parsed.valueOf())?0:(reference-parsed)/86400000;};
function escapeHtml(value){const node=document.createElement("span");node.textContent=value??"";return node.innerHTML.replace(/"/g, '&quot;');}
const pager=adminPager(document.querySelector('#auditCard .table-wrap'),()=>draw());
function draw(){
 visible=records.filter(r=>(active==="all"||r.category===active)&&(range==="all"||age(r.timestamp)<=Number(range))&&`${r.actor} ${r.action} ${r.target} ${r.result}`.toLowerCase().includes(search));
 auditBody.innerHTML=pager.slice(visible).map(r=>`<tr><td>${escapeHtml(r.display)}</td><td>${escapeHtml(r.actor)}</td><td>${escapeHtml(r.action)}</td><td>${escapeHtml(r.target)}</td><td><span class="badge ${/success|retained/i.test(r.result)?"success":"review"}">${escapeHtml(r.result)}</span></td></tr>`).join("");
 visibleCount.textContent=visible.length;auditEmpty.hidden=!!visible.length;
 auditRangeSummary.lastChild.textContent = range === "all" ? " · Showing all retained records" : ` · Showing the last ${range} days`;
}
const trigger=auditSelect.querySelector(".select-trigger"),menu=auditSelect.querySelector(".select-menu");
trigger.onclick=()=>menu.hidden=!menu.hidden;
menu.querySelectorAll("button").forEach(button=>button.onclick=()=>{active=button.dataset.value;trigger.querySelector("span").textContent=button.textContent;menu.hidden=true;draw();});
auditSearch.addEventListener("input",event=>{search=event.target.value.trim().toLowerCase();draw();});
auditRange.addEventListener("change",event=>{range=event.target.value;draw();});
exportCsv.onclick=()=>{const esc=v=>`"${String(v??"").replaceAll('"','""')}"`;const data=[["Timestamp","Actor","Action","Target","Result","Reason","Previous value","New value","Details"],...visible.map(r=>[r.timestamp,r.actor,r.action,r.target,r.result,r.reason,r.before,r.after,r.details])].map(row=>row.map(esc).join(",")).join("\r\n");const url=URL.createObjectURL(new Blob(["\ufeff",data],{type:"text/csv;charset=utf-8"}));const link=document.createElement("a");link.href=url;link.download="milestone-authorized-audit-records.csv";link.click();URL.revokeObjectURL(url);toastCopy.textContent=`${visible.length} record${visible.length===1?"":"s"} exported.`;auditToast.hidden=false;setTimeout(()=>auditToast.hidden=true,3000);};
if(window.adminAuditApi){fetch(window.adminAuditApi,{headers:{Accept:"application/json"}}).then(response=>response.ok?response.json():Promise.reject()).then(databaseRecords=>{records=databaseRecords;draw();}).catch(()=>{auditCard.hidden=true;exportCsv.disabled=true;auditErrorState.hidden=false;});}
const auditState=new URLSearchParams(location.search).get("state");if(auditState==="empty"){auditCard.hidden=true;exportCsv.disabled=true;auditNoActivity.hidden=false;}else if(auditState==="error"){auditCard.hidden=true;exportCsv.disabled=true;auditErrorState.hidden=false;}
