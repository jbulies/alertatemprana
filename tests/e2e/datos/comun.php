<?php
// Ayudas comunes de los scripts de datos de prueba.

/**
 * Contraseña de los usuarios de prueba, de una variable de entorno (no se guarda en el repositorio).
 *
 * @param string $name AT_TEACHER_PASS (profesores, guías y jefes de año) o AT_STUDENT_PASS (estudiantes).
 * @return string
 */
function at_password(string $name): string {
    $value = (string) getenv($name);
    if ($value === '') {
        fwrite(STDERR, "Falta la variable de entorno $name con la contraseña de los usuarios de prueba.\n");
        exit(1);
    }
    return $value;
}
