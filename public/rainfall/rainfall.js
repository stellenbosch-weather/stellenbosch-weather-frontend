'use strict';

const names = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
const stations = {lcao:'LCAO', sb:'Sonbesie', elsenburg:'Elsenburg', tnk:'Stellenbosch (TNK)', mm:'M&M original', ee:'E&E',
    mr:'M&M replacement', rm:'R-M research gauge', dc:'DC (Noordwal-Oos)'};
const firstSonbesieMonth = '2026-10';
const key = (year, i) => year + '-' + String(i + 1).padStart(2,'0');
const total = values => values.length ? values.reduce((s,v) => s + v, 0) : null;
const fmt = v => v == null ? '—' : v.toLocaleString('en-ZA',{minimumFractionDigits:1,maximumFractionDigits:2});


function stationRows(year, id, data, current) {
    return names.map((_, i) => {
        const date = key(year, i);
        const row = data[date];
        const value = id === 'sb' && date < firstSonbesieMonth ? null : row?.value ?? null;
        if (date === current) return {value, complete:false, current:true};
        if (value == null || date > current) return {value, complete:false};
        if (id === 'lcao') return {value, complete:!row.provisional};
        if (id === 'sb' || id === 'dc' || id === 'tnk' || (id === 'elsenburg' && date < '1995-09')) return {value, complete:row.complete === true};
        const days = new Date(Date.UTC(year, i+1, 0)).getUTCDate();
        const expected = id === 'elsenburg' ? (date < '2012-05' ? 1 : days) : days * 1440;
        return {value, complete:row.coverage === expected};
    });
}

// Only the current month may use an incomplete station reading. Chart series stay independent.
function displayMonth(rows) {
    for (const id of ['sb','lcao','tnk','elsenburg','mm','ee','mr','rm','dc']) {
        const row = rows[id];
        if (row?.value == null) continue;
        if (row.current) return {value:row.value, source:stations[id], partial:true};
        if (!row.complete) continue;
        return {value:row.value, source:stations[id]};
    }
    return {value:null};
}

function yearChart(year, series) {
    const panel = document.createElement('section');
    const maximum = Math.max(0,...series.flatMap(s=>s.rows.map(m=>m.value ?? 0)));
    const step = [1,2,5,10,20,25,50,100,200,500].find(n=>n*4>=maximum) || Math.ceil(maximum/4);
    const legend = series.map(({id})=>{
        return '<span class="'+id+'">'+stations[id]+'</span>';
    }).join('');
    const readings = i => series.map(s=>{
        const m = s.rows[i];
        return stations[s.id]+' '+fmt(m.value)+(m.value!=null?' mm'+(m.complete?'':'*'):'');
    }).join(' · ');
    const bars = names.map((name,i)=>{
        const group = series.map(s=>{
            const m = s.rows[i];
            const height = m.value==null ? 0 : Math.max(.6,m.value*25/step);
            return '<i class="'+s.id+(m.complete?'':' partial')+'" style="height:'+height+'%"></i>';
        }).join('');
        return '<button aria-label="'+name+' · '+readings(i)+'">'+group+'<span>'+name+'</span></button>';
    });
    const partial = series.some(s=>s.rows.some(m=>m.value!=null&&!m.complete));
    const key = partial ? '<p class="small text-body-secondary mb-0">* Hatched bars show partial readings.</p>' : '';
    panel.innerHTML='<div class="heading"><h2 class="h5 mb-0">'+year+'</h2><div class="legend">'+legend+'</div></div>'+
        '<div class="chart"><div class="axis">'+[4,3,2,1,0].map(n=>'<span>'+n*step+'</span>').join('')+'</div>'+
        bars.join('')+'<div class="month-tip bg-body border rounded shadow-sm" aria-hidden="true" hidden></div></div>'+key;
    const chart = panel.querySelector('.chart');
    const tip = chart.querySelector('.month-tip');
    const buttons = [...chart.querySelectorAll('button')];
    function hide() {
        tip.hidden = true;
        chart.querySelector('.selected')?.classList.remove('selected');
    }
    function show(i) {
        hide();
        const button = buttons[i];
        button.classList.add('selected');
        tip.innerHTML = '<div class="text-body-secondary mb-1">'+names[i]+' '+year+' (mm)</div>'+
            series.map(({id,rows})=>{
                const m = rows[i];
                const mark = m.value!=null && !m.complete ? '*' : '';
                return '<div class="'+id+'"><span>'+stations[id]+'</span><span>'+fmt(m.value)+mark+'</span></div>';
            }).join('');
        tip.hidden = false;
        const left = button.offsetLeft - tip.offsetWidth - 8;
        const right = button.offsetLeft + button.offsetWidth + 8;
        if ((i<6 ? chart.clientWidth-right-tip.offsetWidth : left) >= 0) {
            tip.style.left = (i>=6 ? left : right)+'px';
            tip.style.bottom = 'auto';
        } else {
            tip.style.left = '0';
            tip.style.bottom = '100%';
        }
    }
    buttons.forEach((button,i)=>{
        button.onfocus = button.onclick = () => show(i);
        button.onpointerenter = e => { if (e.pointerType==='mouse') show(i); };
        button.onblur = hide;
    });
    chart.onpointerleave = e => { if (e.pointerType==='mouse') hide(); };
    chart.onkeydown = e => { if (e.key==='Escape') hide(); };
    return panel;
}

async function rainfall() {
    const el = id => document.getElementById(id);
    const current = new Date(Date.now()+7200000).toISOString().slice(0,7);
    const now = Number(current.slice(0,4));
    async function read(url) {
        const res = await fetch(url);
        if (!res.ok) throw new Error('Unable to retrieve observations');
        return res.json();
    }
    const reference = {}, errors = [];
    const [refResult,oldResult,localResult,dcResult,ghcnResult] = await Promise.allSettled([
        read('archive.php'),read('legacy.json'),read('sonbesie.php'),read('/api/dc-rainfall.json'),read('ghcn.json')
    ]);
    const sb = localResult.value ?? {};
    const legacy = oldResult.value ?? {};
    for (const r of refResult.value ?? []) {
        if (r.values.Rain_mm != null) reference[r.time.slice(0,7)] = {value:Number(r.values.Rain_mm),provisional:r.provisional};
    }
    if (ghcnResult.value) {
        legacy.tnk = ghcnResult.value.tnk;
        legacy.elsenburg = {...ghcnResult.value.elsenburg, ...legacy.elsenburg};
    } else errors.push('Historical NOAA rainfall unavailable.');
    legacy.dc = {};
    for (const [month,value] of Object.entries(dcResult.value ?? {})) {
        legacy.dc[month] = {value,complete:true};
    }
    if (!dcResult.value) errors.push('DC rainfall unavailable.');
    const checked = refResult.value?.at(-1)?.checked_at;
    if (checked) {
        if (Date.now()-Date.parse(checked)>48*3600000) errors.push('LCAO readings are more than two days old.');
    } else errors.push('LCAO data unavailable.');
    if (!oldResult.value) errors.push('Historical stations unavailable.');
    if (localResult.status==='rejected') errors.push('Sonbesie data unavailable.');
    el('status').textContent = errors.join(' ');
    const table = el('history');
    table.innerHTML = '<thead><tr>'+['Year',...names,'Total'].map(n=>'<th scope="col">'+n+'</th>').join('')+'</tr></thead>';
    const body = table.createTBody();
    let expanded;
    function toggle(row, year, series) {
        if (expanded) {
            expanded.querySelector('button').setAttribute('aria-expanded','false');
            expanded.nextElementSibling.remove();
            if (row===expanded) {
                expanded=null;
                window.history.replaceState(null,'',location.pathname);
                return;
            }
        }
        expanded=row;
        row.querySelector('button').setAttribute('aria-expanded','true');
        const detail = document.createElement('tr');
        const cell = detail.insertCell();
        cell.colSpan=14;
        cell.append(yearChart(year,series));
        row.after(detail);
        window.history.replaceState(null,'','?year='+year);
        requestAnimationFrame(()=>{
            if (detail.getBoundingClientRect().bottom>innerHeight || row.getBoundingClientRect().top<0)
                row.scrollIntoView({block:'start'});
        });
    }
    const selected = Number(new URLSearchParams(location.search).get('year'));
    const data = {...legacy, sb, lcao:reference};
    for(let year=now;year>=1878;year--) {
        const series = Object.keys(stations).map(id => ({
            id, rows:stationRows(year, id, data[id] ?? {}, current)
        })).filter(s => s.rows.some(m => m.value != null));
        const months = names.map((_, i) => displayMonth(
            Object.fromEntries(series.map(s => [s.id, s.rows[i]]))));
        const known = months.filter(m=>m.value!=null);
        const sum = total(known.map(m=>m.value));
        const partial = known.length!==12 || known.some(m=>m.partial);
        const row = body.insertRow();
        row.className = partial ? 'year' : 'year complete';
        const cells = months.map((m,i)=>{
            const cell = '<td data-month="'+names[i]+'"';
            if(m.value==null) return cell+'>—</td>';
            const level = Math.min(5, Math.floor(m.value/30));
            return cell+' class="level'+level+'" title="'+m.source+'">'+fmt(m.value)+(m.partial?'*':'')+'</td>';
        });
        row.innerHTML='<th scope="row"><button aria-expanded="false" aria-label="'+year+'">'+year+'</button></th>'+
            cells.join('')+'<td>'+fmt(sum)+(partial && sum!=null?'*':'')+'</td>';
        if (series.length) {
            row.onclick=()=>toggle(row,year,series);
        } else {
            row.querySelector('button').disabled=true;
            row.style.cursor='default';
        }
        if(year===selected) row.click();
    }
}
if (typeof document !== 'undefined') rainfall().catch(()=>{document.getElementById('status').textContent='Rainfall unavailable. Reload to retry.';});
if (typeof module !== 'undefined') module.exports = {stationRows,displayMonth};
