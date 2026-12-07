</main>

<!-- Modal de advertencia (regeneración de llaves) -->
<div class="modal fade" id="modalAdvertencia" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-danger border-2">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="bi bi-exclamation-octagon-fill me-2"></i><span id="modalTitulo">Advertencia</span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p id="modalMensaje" class="mb-3"></p>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="modalAcepto">
                    <label class="form-check-label fw-semibold text-danger" for="modalAcepto">
                        Entiendo las consecuencias y deseo regenerar las llaves.
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="modalConfirmar" disabled>
                    <i class="bi bi-arrow-repeat me-1"></i>Regenerar de todas formas
                </button>
            </div>
        </div>
    </div>
</div>

<footer class="border-top py-3 mt-4 text-center text-muted small">
    Sistemas Operativos · Tema VI: Protección y Seguridad · Instituto Tecnológico de Tuxtla Gutiérrez
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/app.js"></script>
</body>
</html>
