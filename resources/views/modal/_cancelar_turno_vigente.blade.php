{{-- Aviso "ya tiene un turno registrado" (turnoRegistrado = 5): el paciente puede cancelar ahí mismo su turno vigente
     para después sacar el nuevo. Requiere #modalTurnoFail5, #modalTurnoFail5_turnos y #paciente_id en la página. --}}
<script>
  function mostrarModalTurnoFail5(turnosVigentes) {
    var contenedor = document.getElementById("modalTurnoFail5_turnos");
    if (contenedor) {
      var html = '';
      (turnosVigentes || []).forEach(function(t) {
        html += "<div id='turno_vigente_" + t.id + "' style='margin-top: 10px;'>" +
          "Turno del <b>" + t.fecha + "</b> a las <b>" + t.horario + " hs</b> " +
          "<button type='button' class='rodri_button_cancelar_no' onclick='cancelarTurnoVigente(" + t.id + ")'>Cancelar turno</button>" +
          "</div>";
      });
      if (html !== '') {
        html = "<br>Si lo desea, puede cancelarlo ahora y luego elegir el nuevo horario:" + html;
      }
      contenedor.innerHTML = html;
    }
    $('#modalTurnoFail5').modal();
  }

  function cancelarTurnoVigente(turnoId) {
    if (!confirm("¿Está seguro que desea cancelar este turno?")) {
      return;
    }
    $.ajax({
      type:'POST',
      dataType:'JSON',
      url:'/cancelar_turno_vigente_paciente',
      data:{turno_id: turnoId, paciente_id: document.getElementById("paciente_id").value, _token: '{{csrf_token()}}'},
      success:function(data) {
        var fila = document.getElementById("turno_vigente_" + turnoId);
        if (!fila) {
          return;
        }
        if (data.response == 1) {
          fila.innerHTML = "<span class='letrasrojo'><b>Turno cancelado.</b></span> Ya puede elegir el nuevo horario.";
        } else {
          fila.innerHTML += "<br><span class='letrasrojo'>No se pudo cancelar el turno. Comuníquese con el consultorio.</span>";
        }
      }
    });
  }
</script>
