# Copia de seguridad de los buzones de Idital (antes de pasar a 4pymes)

## 1. Datos que necesitáis
- **Servidor IMAP actual de Idital**: aparece en la configuración de cualquier cliente de correo (Outlook o Thunderbird) o en el panel del hosting (Plesk o cPanel). Suele ser `mail.idital.com`, puerto 993 SSL.
- **Lista de cuentas con sus contraseñas.**

## 2. Preparar `cuentas.csv`
Un buzón por línea, sin cabecera:
```
soporte@idital.com,contraseña1
diego@idital.com,contraseña2
```
> Guardad este archivo solo en local, **no lo subáis a git**, y borradlo al terminar.

## 3. Lanzar la copia (Windows, Mac o Linux, con Python 3)
```bash
python3 backup_buzones.py --host mail.idital.com cuentas.csv
```
En Windows: `py backup_buzones.py --host mail.idital.com cuentas.csv`

- Descarga **todas las carpetas** (Bandeja de entrada, Enviados, Borradores, subcarpetas…).
- **No toca nada en el servidor**: abre las carpetas en solo lectura y no marca ningún mensaje como leído.
- Si se corta, se vuelve a lanzar y **solo descarga lo que falta**.
- Al final muestra un resumen con el número de mensajes por cuenta.

## 4. Qué queda en disco
```
copia-buzones/
  soporte@idital.com/
    eml/INBOX/1.eml, 2.eml …      ← un archivo por mensaje
    mbox/INBOX.mbox, Enviados.mbox ← un archivo por carpeta
```
- **.mbox**: se importa en Thunderbird con el complemento *ImportExportTools NG*.
- **.eml**: se abre con doble clic en Outlook, Thunderbird o Mail.

Comprobad que el número de mensajes del resumen coincide, más o menos, con el que muestra el webmail de cada cuenta. Después guardad la carpeta en un disco externo o en Drive.

## Opcional: copiar directamente de Idital a 4pymes
Si los buzones ya están creados en 4pymes, `imapsync` copia servidor a servidor, con carpetas y estados de leído o no leído:
```bash
imapsync --host1 mail.idital.com --user1 diego@idital.com --password1 'XXX' \
         --host2 IMAP_DE_4PYMES  --user2 diego@idital.com --password2 'YYY'
```
Haced antes la copia local de los puntos 1 a 4. Así tenéis respaldo aunque falle la migración. Después del cambio de MX, volved a lanzar imapsync para traer el correo que haya entrado entretanto.
