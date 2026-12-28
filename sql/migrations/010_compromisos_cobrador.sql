-- Cobrador asignado a mano a un compromiso de pago. NULL = lo cobra el del cliente (contactos.cobrador_nombre, que
-- viene de SAS). Correr ANTES de subir el código que la usa.

ALTER TABLE compromisos
    ADD COLUMN cobrador_nombre VARCHAR(100) DEFAULT NULL AFTER nota;
