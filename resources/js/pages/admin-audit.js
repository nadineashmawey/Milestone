const records = [
 {timestamp:"2026-10-18 10:42",display:"Today · 10:42",actor:"University Admin",action:"Assigned TA role",target:"Sara Ahmed",result:"Success",category:"role",reason:"Verified staff request",before:"Student",after:"TA",details:"Approved university email and active account."},
 {timestamp:"2026-10-17 15:18",display:"Yesterday · 3:18",actor:"University Admin",action:"Imported course roster",target:"CS 490 · 24 students",result:"Success",category:"course",reason:"Validated CSV",before:"0 roster records",after:"24 roster records",details:"Identical duplicates skipped; conflicting rows retained for review."},
 {timestamp:"2026-10-05 09:12",display:"Oct 5 · 9:12",actor:"University Admin",action:"Deactivated account",target:"Nadia Karim",result:"History retained",category:"account",reason:"Administrative request",before:"Active",after:"Deactivated",details:"Historical submissions and role history remain available."},
 {timestamp:"2026-10-03 13:05",display:"Oct 3 · 1:05",actor:"University Admin",action:"Transferred ownership",target:"Database Systems",result:"Success",category:"project",reason:"Professor departure",before:"Professor Omar Malik",after:"Dr. Lina Haddad",details:"Project history, submissions and grades were preserved."},
 {timestamp:"2026-10-01 08:30",display:"Oct 1 · 8:30",actor:"University Admin",action:"Activated account",target:"Omar Said",result:"Success",category:"account",reason:"Account access restored",before:"Deactivated",after:"Active",details:"The existing account and retained history were restored."},
];
(window.adminSessionAudit || []).reverse().forEach(entry => records.unshift({
 timestamp: entry.time, display: entry.time, actor: entry.actor, action: entry.action,
 target: entry.target, result: entry.result, category: /import|course|semester/i.test(entry.action) ? "course" : /project|ownership/i.test(entry.action) ? "project" : /role/i.test(entry.action) ? "role" : "account",
 reason: entry.reason || "Completed demonstration action", before: entry.before || "—", after: entry.after || "—", details: entry.details || "—"
}));
let active="all", visible=[], search="", range=30;
const reference=new Date("2026-10-18T23:59:59");
const age=(stamp)=>{const parsed=new Date(stamp.replace(" ","T"));return Number.isNaN(parsed.valueOf())?0:(reference-parsed)/86400000;};
function escapeHtml(value){const node=document.createElement("span");node.textContent=value??"";return node.innerHTML;}
function draw(){
 visible=records.filter(r=>(active==="all"||r.category===active)&&(range==="all"||age(r.timestamp)<=Number(range))&&`${r.actor} ${r.action} ${r.target} ${r.result}`.toLowerCase().includes(search));
 auditBody.innerHTML=visible.map((r,index)=>`<tr tabindex="0" role="button" data-audit="${index}"><td>${escapeHtml(r.display)}</td><td>${escapeHtml(r.actor)}</td><td>${escapeHtml(r.action)}</td><td>${escapeHtml(r.target)}</td><td><span class="badge ${/success|retained/i.test(r.result)?"success":"review"}">${escapeHtml(r.result)}</span></td></tr>`).join("");
 visibleCount.textContent=visible.length;auditEmpty.hidden=!!visible.length;
 auditRangeSummary.lastChild.textContent = range === "all" ? " · Showing all retained records" : ` · Showing the last ${range} days`;
 document.querySelectorAll("[data-audit]").forEach(row=>{const open=()=>openDetail(visible[Number(row.dataset.audit)]);row.addEventListener("click",open);row.addEventListener("keydown",e=>{if(e.key==="Enter"||e.key===" "){e.preventDefault();open();}});});
}
const trigger=auditSelect.querySelector(".select-trigger"),menu=auditSelect.querySelector(".select-menu");
trigger.onclick=()=>menu.hidden=!menu.hidden;
menu.querySelectorAll("button").forEach(button=>button.onclick=()=>{active=button.dataset.value;trigger.querySelector("span").textContent=button.textContent;menu.hidden=true;draw();});
auditSearch.addEventListener("input",event=>{search=event.target.value.trim().toLowerCase();draw();});
auditRange.addEventListener("change",event=>{range=event.target.value;draw();});
function openDetail(record){auditDetailTitle.textContent=record.action;auditDetailResult.textContent=record.result;auditDetailList.innerHTML=[["Timestamp",record.timestamp],["Actor",record.actor],["Target record",record.target],["Reason",record.reason],["Previous value",record.before],["New value",record.after],["Authorized details",record.details]].map(([label,value])=>`<div><dt>${escapeHtml(label)}</dt><dd>${escapeHtml(value)}</dd></div>`).join("");auditDetailOverlay.hidden=false;auditDetail.classList.add("open");auditDetail.setAttribute("aria-hidden","false");}
function closeDetail(){auditDetailOverlay.hidden=true;auditDetail.classList.remove("open");auditDetail.setAttribute("aria-hidden","true");}
closeAuditDetail.addEventListener("click",closeDetail);auditDetailOverlay.addEventListener("click",closeDetail);
exportCsv.onclick=()=>{const esc=v=>`"${String(v??"").replaceAll('"','""')}"`;const data=[["Timestamp","Actor","Action","Target","Result","Reason","Previous value","New value","Details"],...visible.map(r=>[r.timestamp,r.actor,r.action,r.target,r.result,r.reason,r.before,r.after,r.details])].map(row=>row.map(esc).join(",")).join("\r\n");const url=URL.createObjectURL(new Blob(["\ufeff",data],{type:"text/csv;charset=utf-8"}));const link=document.createElement("a");link.href=url;link.download="milestone-authorized-audit-records.csv";link.click();URL.revokeObjectURL(url);toastCopy.textContent=`${visible.length} record${visible.length===1?"":"s"} exported.`;auditToast.hidden=false;setTimeout(()=>auditToast.hidden=true,3000);};
draw();
const auditState=new URLSearchParams(location.search).get("state");if(auditState==="empty"){auditCard.hidden=true;exportCsv.disabled=true;auditNoActivity.hidden=false;}else if(auditState==="error"){auditCard.hidden=true;exportCsv.disabled=true;auditErrorState.hidden=false;}
