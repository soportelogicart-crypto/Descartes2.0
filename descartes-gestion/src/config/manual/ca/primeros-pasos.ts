import type { CapituloManual } from '../types'

export const capituloPrimerosPasos: CapituloManual = {
  id: 'primeros-pasos',
  numero: '1',
  titulo: 'Primers passos',
  descripcion:
    'Instal·lació inicial, inici de sessió, pantalla principal, barra superior, pestanyes, ajuda contextual (F1), novetats i mode sense connexió.',
  guias: [
    {
      id: 'primeros-pasos-instalacion',
      titulo: 'Instal·lació inicial i connexió a la base de dades',
      resumen:
        'Com vincular l\'equip a una empresa i configurar la connexió amb la base de dades SQL Server o MySQL en arrencar per primera vegada.',
      rutas: ['/instalacion', '/configuracion/base-datos'],
      etiquetas: [
        'instal·lacio',
        'base de dades',
        'sql server',
        'mysql',
        'connexio',
        'empresa',
        'clau',
        'vincular pc',
        'servidor',
      ],
      pasos: [
        {
          titulo: 'Vincular aquest PC a una empresa',
          detalle:
            'Al bloc «Aquest PC», introdueix l\'«Identificador d\'aquest PC» (identificador de l\'empresa) i la «Clau» facilitada en crear la instal·lació, i prem «Desar en aquest PC». Canviar aquest vincle només afecta aquest equip.',
        },
        {
          titulo: 'Triar el motor i el tipus de connexió',
          detalle:
            'A «Motor de la base» selecciona «SQL Server» o «MySQL». Si tries SQL Server, indica a «Tipus de connexió» si és «Servidor local / xarxa» o «Base de dades al núvol».',
        },
        {
          titulo: 'Emplenar les dades del servidor',
          detalle:
            'Completa el servidor o URL (per exemple, localhost, .\\SQLEXPRESS o l\'adreça de xarxa), el «Nom de la base de dades», l\'usuari i la contrasenya. A SQL Server pots marcar «Confiar en el certificat del servidor».',
        },
        {
          titulo: 'Comprovar la connexió',
          detalle:
            'Prem «Comprovar» per verificar que l\'API connecta correctament amb el servidor. Si la prova té èxit, es mostra el bloc «Detall de connexió» amb el servidor i la base de dades detectats.',
        },
        {
          titulo: 'Connectar i preparar les taules',
          detalle:
            'Prem «Connectar i preparar» per actualitzar les taules necessàries i preparar l\'accés administrador. En acabar, veuràs les credencials inicials (per defecte ADM / admin123) i el botó «Anar al login».',
        },
        {
          titulo: 'Crear una segona instal·lació (opcional)',
          detalle:
            'Si necessites una segona base de dades al mateix servidor API, indica un identificador al bloc «Nova instal·lació» i prem «Crear instal·lació» per generar la seva clau i vincular l\'equip.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Primer arrencada en un equip de botiga',
          escenario:
            'Obres Descartes 2.0 en un PC nou que encara no està vinculat a cap empresa ni té connexió configurada.',
          resultado:
            'El programa et porta automàticament a la pantalla d\'instal·lació. Introdueixes l\'identificador d\'empresa, les dades de SQL Server, prems «Connectar i preparar» i, en finalitzar, accedeixes al login amb el botó «Anar al login».',
        },
      ],
      consejos: [
        'Si «Aquest PC» és buit, prémer «Comprovar» o «Connectar i preparar» modifica la base de producció comuna dels equips sense identificador.',
        'Si ja hi ha una connexió vàlida i no canvies servidor, base de dades ni usuari, pots deixar la contrasenya buida per mantenir la desada al servidor.',
        'Si apareix l\'avís que falten canvis de taules, prem «Connectar i preparar» abans d\'intentar entrar.',
      ],
    },
    {
      id: 'primeros-pasos-login',
      titulo: 'Inici de sessió i configuració de l\'equip',
      resumen:
        'Com accedir amb el teu usuari i contrasenya i assignar l\'empresa i el lloc de treball la primera vegada que entres des d\'un equip.',
      rutas: ['/login'],
      etiquetas: [
        'login',
        'entrar',
        'usuari',
        'contrasenya',
        'clau',
        'empresa',
        'lloc',
        'equip',
        'sessio',
      ],
      pasos: [
        {
          titulo: 'Indicar l\'empresa (només al navegador web)',
          detalle:
            'Si accedeixes des del navegador web, escriu al camp «Empresa» l\'identificador que t\'ha donat el teu proveïdor. A l\'aplicació d\'escriptori (Electron) aquest camp no apareix perquè l\'equip ja està vinculat.',
        },
        {
          titulo: 'Introduir usuari i contrasenya',
          detalle:
            'Escriu el teu «Usuari» i la teva «Contrasenya» i prem «Entrar». A l\'aplicació d\'escriptori, el programa proposa automàticament l\'últim usuari amb què vas entrar en aquella instal·lació.',
        },
        {
          titulo: 'Configurar l\'equip la primera vegada',
          detalle:
            'Si l\'equip encara no té lloc assignat, en entrar s\'obre la finestra «Configuració d\'aquest equip». Al navegador, escriu un «Identificador d\'aquest equip» fix (per exemple, CAIXA21); a l\'escriptori es detecta automàticament el nom del PC.',
        },
        {
          titulo: 'Seleccionar Empresa i Lloc',
          detalle:
            'Tria l\'«Empresa» (botiga) i el «Lloc» als desplegables i prem «Desar». Si al navegador ja existia aquest identificador al servidor, en sortir del camp se\'n recupera la configuració automàticament.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Canviar d\'empresa al navegador web',
          escenario:
            'Has treballat a l\'empresa A des del navegador i necessites entrar ara a l\'empresa B.',
          resultado:
            'A la pantalla d\'accés escrius l\'identificador de l\'empresa B i les teves credencials; el programa tanca abans la sessió de l\'empresa A i obre la nova sessió.',
        },
      ],
      consejos: [
        'A l\'aplicació d\'escriptori, la configuració del lloc es desa al disc del PC i no es perd encara que s\'esborri la memòria cau.',
        'Al navegador web, si esborres les dades del navegador, torna a escriure el mateix «Identificador d\'aquest equip» per recuperar l\'empresa i el lloc desats al servidor.',
      ],
    },
    {
      id: 'primeros-pasos-entorno',
      titulo: 'Pantalla principal, barra superior i menú lateral',
      resumen:
        'Com orientar-te a la pantalla d\'inici, utilitzar el menú lateral i aprofitar els controls de la barra superior.',
      rutas: ['/'],
      etiquetas: [
        'inici',
        'pantalla principal',
        'menu lateral',
        'barra superior',
        'carpeta compartida',
        'administrador',
        'sortir',
        'configuracio',
        'menu abreujat',
      ],
      pasos: [
        {
          titulo: 'Revisar la barra superior',
          detalle:
            'A la part esquerra veuràs el títol de la pantalla actual. A la part dreta apareixen la botiga activa (o selector de botiga), la icona de «Carpeta compartida» si està configurada, el nom de la base de dades, el botó «? Ajuda» i el teu nom d\'usuari juntament amb el teu rol (per exemple, Administrador).',
        },
        {
          titulo: 'Obrir mòduls des del menú lateral',
          detalle:
            'Utilitza el menú de l\'esquerra per desplegar les seccions disponibles segons els teus permisos: Manteniment, Compres, Etiquetes, Vendes, Facturació, Inventari, Llistats, Novetats, TPV, Restaurant (si està actiu) i Utilitats. En passar el ratolí per les opcions es mostren ajudes flotants si les tens activades.',
        },
        {
          titulo: 'Utilitzar Carpeta compartida des de la barra superior',
          detalle:
            'Si l\'empresa té configurada una carpeta compartida, prem la icona groga de carpeta a la barra superior per obrir l\'explorador de fitxers en una finestra emergent. Prem la «×» o la tecla Escape per tancar-la.',
        },
        {
          titulo: 'Accedir a Configuració i tancar sessió',
          detalle:
            'A la part inferior del menú lateral tens els botons «Configuració» i «Sortir». Prémer «Sortir» tanca la teva sessió, neteja les pestanyes obertes i torna a la pantalla d\'inici de sessió.',
        },
        {
          titulo: 'Menú abreujat i mode pantalla completa al TPV',
          detalle:
            'Si la botiga té activat el «Menú abreujat», el menú lateral es recull en una franja d\'icones i el pots desplegar amb el botó «☰». Al TPV o Restaurant, si el lloc té «Ocultar menú al TPV», el menú lateral s\'oculta i la barra superior mostra els botons «☰ Menú» (per tornar a l\'inici) i «Sortir».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Comprovar si un usuari té permís per a un mòdul',
          escenario:
            'Un caixer intenta obrir un llistat o secció per a la qual el seu rol no té permís.',
          resultado:
            'Les opcions sense permís apareixen desactivades al menú lateral. Si intenta accedir directament per enllaç, torna a la pantalla d\'inici amb un avís en vermell i el botó «Entès».',
        },
      ],
      consejos: [
        'Si una secció del menú apareix atenuada i no es pot prémer, vol dir que el teu rol no té permís de visualització per a aquell mòdul.',
        'L\'opció de SII dins de Facturació només apareix si la botiga activa té marcat «Declara SII» a la seva fitxa.',
      ],
    },
    {
      id: 'primeros-pasos-pestanas',
      titulo: 'Navegació amb pestanyes i canvi de botiga',
      resumen:
        'Com alternar entre diverses pantalles obertes amb la barra de pestanyes i canviar de botiga activa quan treballes en multibotiga.',
      rutas: ['/'],
      etiquetas: [
        'pestanyes',
        'tabs',
        'canviar botiga',
        'multibotiga',
        'selector botiga',
        'tancar pestanya',
        'lloc',
      ],
      pasos: [
        {
          titulo: 'Obrir i alternar pestanyes',
          detalle:
            'Cada pantalla que obres des del menú s\'afegeix automàticament a la barra de pestanyes situada sota la capçalera, fins a un màxim de 8 pestanyes obertes alhora. Prem qualsevol pestanya per tornar-hi sense perdre l\'estat de la consulta.',
        },
        {
          titulo: 'Agrupació de llistats i fitxes',
          detalle:
            'Els mòduls de Vendes, Compres (albarans, comandes, factures, pendents d\'estoc), Articles, Clients i Llistat d\'estoc reutilitzen una única pestanya per al seu llistat i les seves fitxes, evitant omplir la barra amb pestanyes repetides.',
        },
        {
          titulo: 'Tancar pestanyes de forma segura',
          detalle:
            'Només la pestanya activa mostra la creu «×» per tancar-la, cosa que evita tancaments accidentals en pantalles tàctils. En llocs amb ratolí, fer doble clic sobre una pestanya tanca totes les altres.',
        },
        {
          titulo: 'Canviar de botiga des de la barra superior',
          detalle:
            'Si el teu lloc té més d\'una botiga assignada, a la barra superior veuràs un desplegable amb el nom de les botigues. Selecciona una altra botiga per canviar el context de treball i actualitzar les pantalles a aquella botiga.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Consultar una altra botiga sense tancar sessió',
          escenario:
            'Un encarregat està revisant vendes a la Botiga 01 i vol consultar la situació de la Botiga 02.',
          resultado:
            'Selecciona la Botiga 02 al desplegable de la barra superior i les vistes s\'actualitzen automàticament per mostrar les dades de la Botiga 02.',
        },
      ],
      consejos: [
        'Quan ja hi ha 8 pestanyes obertes i n\'obres una novena, el programa tanca automàticament la pestanya més antiga que no sigui l\'activa.',
        'Si només tens una botiga assignada al lloc, la barra superior mostra el nom de la botiga com a text fix en lloc d\'un desplegable.',
      ],
    },
    {
      id: 'primeros-pasos-ayuda-novedades',
      titulo: 'Manual d\'ajuda (F1) i Novetats',
      resumen:
        'Com obrir l\'ajuda contextual des de qualsevol pantalla, cercar guies o imprimir el manual en PDF, i consultar les últimes novetats del programa.',
      rutas: ['/ayuda', '/novedades'],
      etiquetas: [
        'ajuda',
        'manual',
        'f1',
        'cercar ajuda',
        'imprimir pdf',
        'novetats',
        'canvis',
        'actualitzacions',
      ],
      pasos: [
        {
          titulo: 'Obrir l\'ajuda contextual amb F1 o el botó Ajuda',
          detalle:
            'Des de qualsevol pantalla, prem la tecla F1 o el botó «? Ajuda» de la barra superior. El manual s\'obre directament a la guia relacionada amb la pantalla en què estaves treballant.',
        },
        {
          titulo: 'Cercar al manual i navegar per capítols',
          detalle:
            'Escriu paraules clau al cercador superior (per exemple: factura, sincronitzar, NIF, estoc, tiquet) o recorre l\'índex de capítols de l\'esquerra. Si canvies de guia, pots tornar a la de la teva pantalla amb el botó «Anar a l\'ajuda de la teva pantalla».',
        },
        {
          titulo: 'Anar a la pantalla o imprimir en PDF',
          detalle:
            'Utilitza el botó «Obrir pantalla →» a la part superior d\'una guia per anar directament al mòdul explicat. Si vols desar o imprimir la documentació, prem «Imprimir / PDF (aquesta guia)» o «Imprimir / PDF (manual complet)».',
        },
        {
          titulo: 'Consultar les novetats del programa',
          detalle:
            'Al menú lateral, prem «Novetats» per veure l\'historial de millores i canvis recents ordenats del més nou al més antic.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Resoldre un dubte ràpid sense sortir del mòdul',
          escenario:
            'Ets en una pantalla de facturació i vols revisar els passos abans de llançar un procés.',
          resultado:
            'Prems F1, s\'obre el manual en una nova pestanya amb la guia d\'aquesta pantalla i, en acabar de llegir-la, tornes a la teva pestanya anterior sense perdre les dades introduïdes.',
        },
      ],
      consejos: [
        'Si una guia inclou captures de pantalla, pots prémer sobre la imatge per ampliar-la.',
        'La secció «Novetats» es mostra en l\'idioma configurat a la teva sessió (espanyol, català o anglès).',
      ],
    },
    {
      id: 'primeros-pasos-sin-conexion',
      titulo: 'Treball sense connexió i vendes pendents',
      resumen:
        'Com avisa l\'aplicació d\'escriptori quan es perd internet, quines operacions continuen disponibles en mode local i com revisar les vendes pendents d\'enviar.',
      rutas: ['/'],
      etiquetas: [
        'sense connexio',
        'offline',
        'mode local',
        'vendes pendents',
        'sincronitzar',
        'reintentar',
        'exportar',
        'electron',
      ],
      pasos: [
        {
          titulo: 'Identificar l\'estat de connexió a la banda superior',
          detalle:
            'A l\'aplicació d\'escriptori (Electron), si hi ha un problema de xarxa apareix una banda a la part superior de la finestra: vermella («SENSE CONNEXIÓ — Treballant en mode local»), groga («Connexió inestable amb el servidor»), blava mentre s\'envien vendes en recuperar internet o taronja si hi ha vendes pendents amb error o que requereixen iniciar sessió.',
        },
        {
          titulo: 'Llegir l\'avís de tall de connexió',
          detalle:
            'En perdre\'s la connexió es mostra una finestra indicant què funciona en mode local: venda al TPV cobrant en efectiu, tancament com a albarà per a clients de crèdit (amb número provisional fins que s\'enviï) i consulta d\'articles i clients en només lectura. Prem «Entès» o «Anar al TPV».',
        },
        {
          titulo: 'Revisar la cua de vendes pendents',
          detalle:
            'Quan hi hagi vendes pendents o amb error, prem el botó «Vendes pendents» a la banda superior per obrir la finestra «Vendes pendents d\'enviar» amb el número provisional, data, import i estat de cada operació.',
        },
        {
          titulo: 'Reintentar o exportar vendes pendents',
          detalle:
            'En tornar la connexió, les vendes s\'envien soles i es mostra un avís amb els tiquets assignats. Si alguna falla, utilitza «Reintentar» a la seva fila, «Reintentar totes» o «Exportar» per desar una còpia de seguretat.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Tall d\'internet en hora punta al TPV',
          escenario:
            'Cau la línia d\'internet de la botiga mentre cobres a caixa des de l\'aplicació d\'escriptori.',
          resultado:
            'Apareix la banda vermella i l\'avís de mode local. Continues cobrant en efectiu amb numeració provisional; en tornar internet, la banda passa a blava, envia els tiquets automàticament i et confirma el rang de números oficials assignats.',
        },
      ],
      consejos: [
        'En mode local no estan disponibles el cobrament amb targeta del propi equip, vals, fidelització, tiquets en espera ni la resta de menús de gestió.',
        'Si la botiga utilitza TicketBAI, l\'avís t\'indicarà que no es pot vendre sense connexió.',
        'Si apareix l\'avís que el rellotge de l\'equip no coincideix amb el del servidor, revisa la data i hora de Windows per evitar incidències en sincronitzar.',
      ],
    },
  ],
}
