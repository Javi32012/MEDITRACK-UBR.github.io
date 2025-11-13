// admin/js/panel_del_administrador.js
// Flujo para registrar especialistas (two-step). Devuelve mensajes según JSON del servidor.

(function(){
  'use strict';

  // helpers
  const $ = id => document.getElementById(id);
  function show(el){ if(!el) return; el.classList.remove('hidden'); el.style.display = 'block'; }
  function hide(el){ if(!el) return; el.classList.add('hidden'); el.style.display = 'none'; }
  function setMsg(text, type='info'){
    const m = $('message');
    if(!m){ alert(text); return; }
    m.textContent = text;
    m.style.display = 'block';
    m.style.borderLeft = type === 'error' ? '6px solid #f2bdbd' : '6px solid #c8b89b';
    clearTimeout(m._t); m._t = setTimeout(()=> m.style.display = 'none', 6000);
  }

  // estado
  const datosEspecialista = { nombre:'', apellido:'', fecha_de_nacimiento:'', cedula_profesional:'', especialidad:'' };
  let envioEnProgreso = false;

  document.addEventListener('DOMContentLoaded', () => {
    const panelEspec = $('panel_form_especialista');
    const panelUser = $('panel_form_usuario');
    const btnNav = $('btnRegistrarEspecialista');
    const btnHorario = $('btnCambiarHorarios');
    const btnSiguiente = $('btnSiguiente');
    const btnCancelarEspec = $('btnCancelarEspec');
    const btnCancelarUser = $('btnCancelarUser');
    const btnRegistrar = $('btnRegistrar');
    const formUsuario = $('formulario_usuario');

    if(!panelEspec || !panelUser || !btnNav || !formUsuario){
      console.error('Faltan elementos DOM. Revisa IDs en HTML y que este script se cargue después del DOM o use DOMContentLoaded.');
      return;
    }

    // nav open
    btnNav.addEventListener('click', ()=>{ show(panelEspec); hide(panelUser); const n=$('nombre'); if(n) n.focus(); });

    if(btnHorario) btnHorario.addEventListener('click', ()=> alert('Funcionalidad Cambiar horarios pendiente.'));

    // siguiente (valida datos del especialista)
    btnSiguiente && btnSiguiente.addEventListener('click', (e)=>{
      e.preventDefault();
      const nombre = ($('nombre')||{}).value.trim();
      const apellido = ($('apellido')||{}).value.trim();
      const fecha = ($('fecha_de_nacimiento')||{}).value.trim();
      const ced = ($('cedula_profesional')||{}).value.trim();
      const esp = ($('especialidad')||{}).value.trim();
      if(!nombre||!apellido||!fecha||!ced||!esp){ setMsg('Completa todos los campos del primer formulario','error'); return; }
      if(!/^\d{4}-\d{2}-\d{2}$/.test(fecha)){ setMsg('Fecha inválida (AAAA-MM-DD)','error'); return; }

      datosEspecialista.nombre = nombre;
      datosEspecialista.apellido = apellido;
      datosEspecialista.fecha_de_nacimiento = fecha;
      datosEspecialista.cedula_profesional = ced;
      datosEspecialista.especialidad = esp;

      hide(panelEspec); show(panelUser); const efi = $('email'); if(efi) efi.focus();
    });

    // cancelar
    btnCancelarEspec && btnCancelarEspec.addEventListener('click', (e)=>{ e.preventDefault(); resetAll(); });
    btnCancelarUser && btnCancelarUser.addEventListener('click', (e)=>{ e.preventDefault(); resetAll(); });

    function resetAll(){
      document.querySelectorAll('#panel_form_especialista input, #panel_form_especialista select, #panel_form_usuario input').forEach(i => i.value = '');
      datosEspecialista.nombre = ''; datosEspecialista.apellido=''; datosEspecialista.fecha_de_nacimiento=''; datosEspecialista.cedula_profesional=''; datosEspecialista.especialidad='';
      hide(panelEspec); hide(panelUser);
    }

    // registrar -> fetch
    btnRegistrar && btnRegistrar.addEventListener('click', async (ev)=>{
      ev.preventDefault();
      if(envioEnProgreso) return;
      const email = ($('email')||{}).value.trim();
      const emailc = ($('email_confirmacion')||{}).value.trim();
      const usuario = ($('usuario')||{}).value.trim();
      const pass = ($('password')||{}).value;
      const passc = ($('password_confirmacion')||{}).value;

      if(!email||!emailc||!usuario||!pass||!passc){ setMsg('Completa todos los campos de usuario','error'); return; }
      if(email !== emailc){ setMsg('Los correos no coinciden','error'); return; }
      if(pass !== passc){ setMsg('Las contraseñas no coinciden','error'); return; }
      if(pass.length < 6){ setMsg('Contraseña mínimo 6 caracteres','error'); return; }
      if(!datosEspecialista.nombre){ setMsg('Faltan datos del especialista','error'); return; }

      const fd = new FormData();
      fd.append('nombre', datosEspecialista.nombre);
      fd.append('apellido', datosEspecialista.apellido);
      fd.append('fecha_de_nacimiento', datosEspecialista.fecha_de_nacimiento);
      fd.append('cedula_profesional', datosEspecialista.cedula_profesional);
      fd.append('especialidad', datosEspecialista.especialidad);
      fd.append('email', email);
      fd.append('usuario', usuario);
      fd.append('password', pass);

      // action robusto: toma action del form (relativa a la ubicación del HTML)
      let actionUrl = formUsuario.getAttribute('action') || 'php/insertar_especialista.php';

      envioEnProgreso = true;
      document.querySelectorAll('#panel_form_usuario button').forEach(b => b.disabled = true);

      try {
        const res = await fetch(actionUrl, { method:'POST', body: fd, credentials:'same-origin' });
        const text = await res.text();
        let json = null;
        try { json = text ? JSON.parse(text) : null; } catch(e) { json = null; }

        if(res.ok){
          if(json && json.success){
            setMsg(json.message || 'Especialista registrado correctamente', 'info');
            resetAll();
          } else if(json && !json.success){
            setMsg(json.message || 'Error en servidor', 'error');
          } else {
            // OK pero texto no-JSON
            setMsg(text || 'Operación completada', 'info');
            resetAll();
          }
        } else {
          // error HTTP
          const serverMsg = (json && json.message) ? json.message : (text || `Error ${res.status}`);
          setMsg(serverMsg, 'error');
        }
      } catch (err) {
        console.error('Fetch error:', err);
        setMsg('Error de red o servidor. Mira consola y Network.', 'error');
      } finally {
        envioEnProgreso = false;
        document.querySelectorAll('#panel_form_usuario button').forEach(b => b.disabled = false);
      }
    });

    // Enter en formulario usuario dispara registro
    formUsuario.addEventListener('keydown', (e)=>{
      if(e.key === 'Enter'){ e.preventDefault(); const btn = $('btnRegistrar'); if(btn) btn.click(); }
    });

  }); // DOMContentLoaded
})();