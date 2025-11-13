document.addEventListener('DOMContentLoaded', ()=>{
    const expedienteEl = document.getElementById('expediente');
    const form = document.getElementById('form_paciente');
    const btnRegistrar = document.getElementById('btnRegistrar');
    const btnCancelar = document.getElementById('btnCancelar');
    const expedienteHelp = document.getElementById('expediente_help');

    // Función para obtener siguiente expediente
    const obtenerExpediente = ()=>{
        fetch('../php/get_next_expediente.php')
        .then(r=>r.json())
        .then(data=>{
            if(data && data.success && data.expediente){
                expedienteEl.value = data.expediente;
                if(expedienteHelp) expedienteHelp.textContent = 'Siguiente disponible: '+data.expediente;
            }
        })
        .catch(err=>console.error('Error al obtener expediente:', err));
    };

    // Auto-completar al click o focus
    expedienteEl.addEventListener('focus', obtenerExpediente);
    expedienteEl.addEventListener('click', obtenerExpediente);

    btnCancelar.addEventListener('click', ()=> form.reset());

    form.addEventListener('submit', e=>{
        e.preventDefault();
        const fd = new FormData(form);

        btnRegistrar.disabled=true;
        btnRegistrar.textContent='Guardando...';

        fetch('../php/insertar_pacientes.php',{
            method:'POST',
            body:fd
        })
        .then(r=>r.json())
        .then(json=>{
            btnRegistrar.disabled=false;
            btnRegistrar.textContent='Registrar Paciente';
            if(json.success){
                alert(json.message+'\nExpediente: '+json.expediente_assigned);
                form.reset();
            } else {
                alert(json.message);
                if(json.expediente_suggest) expedienteEl.value=json.expediente_suggest;
            }
        })
        .catch(err=>{
            btnRegistrar.disabled=false;
            btnRegistrar.textContent='Registrar Paciente';
            alert('Error al registrar paciente: '+err);
            console.error(err);
        });
    });
});
