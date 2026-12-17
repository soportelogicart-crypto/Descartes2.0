import type { CapituloManual } from '../types'

export const capituloRestaurante: CapituloManual = {
  id: 'restaurante',
  numero: '4',
  titulo: 'Restaurant',
  descripcion: 'Activació del mòdul per botiga, mapa de sales i taules, comandes a cuina, divisió de comptes i pantalles de cuina.',
  guias: [
    {
      id: 'restaurante-activacion-y-mapa',
      titulo: 'Activació del mòdul i mapa de taules',
      resumen: 'Com activar les funcions de restaurant a cada botiga, triar l\'aspecte visual i obrir taules des del plànol de sales.',
      rutas: ['/restaurante'],
      etiquetas: [
        'restaurant',
        'activar restaurant',
        'mapa de taules',
        'planol',
        'sales',
        'salo',
        'obrir taula',
        'comensals',
        'skin',
        'botigues',
      ],
      pasos: [
        {
          titulo: 'Activar el mòdul a la fitxa de la botiga',
          detalle:
            'Ves a Manteniment → Botigues, obre la botiga que treballa amb sala i marca la casella «Restaurant (taules, cuines i comandes de sala)». Si vols assignar cada plat a un comensal en prendre nota, marca també «Restaurant: demanar comensal a cada producte».',
        },
        {
          titulo: 'Triar l\'aspecte visual (skin) de la botiga',
          detalle:
            'A la mateixa fitxa de botiga pots seleccionar el camp «Aspecte del TPV i les sales (skin)» (per exemple, Clàssic o Bodegas Loxarel) per adaptar els colors del plànol, les taules i la barra superior del TPV.',
        },
        {
          titulo: 'Canviar de sala i revisar l\'estat del plànol',
          detalle:
            'En entrar a Restaurant veuràs a la capçalera les pestanyes de cada sala amb el nombre de taules obertes. Prem una pestanya per canviar de sala o prem «Actualitzar» per refrescar el plànol manualment (a més s\'actualitza sol cada 20 segons).',
        },
        {
          titulo: 'Obrir una taula lliure o entrar en una d\'ocupada',
          detalle:
            'Prem una taula lliure per obrir el quadre «Quants comensals?» i tria el nombre de persones; el compte es crea amb la tarifa de la sala i s\'obre a l\'instant. Si la taula ja està ocupada, en prémer-la entres directament al seu compte.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Obrir una taula de terrassa per a 4 comensals',
          escenario: 'Arriben quatre clients a la sala Terrassa i la taula 6 apareix lliure al plànol.',
          resultado: 'Prem la pestanya Terrassa, toca la taula 6 i selecciona 4 a «Quants comensals?». La taula passa a ocupada amb la tarifa configurada per a Terrassa i s\'obre la pantalla de comanda.',
        },
      ],
      consejos: [
        'La secció Restaurant del menú lateral només apareix quan la botiga activa té marcada la casella de restaurant. Si en entrar apareix l\'avís que les funcions de restaurant no estan activades en aquesta botiga, revisa la fitxa de la botiga i recarrega el context.',
        'Si una taula mostra l\'etiqueta «En ús», un altre lloc està editant el seu compte en aquell moment; en entrar podràs veure qui la té oberta i prendre el control si aquell terminal s\'ha quedat bloquejat.',
        'Si treballes sense connexió, el plànol mostra un avís amb l\'hora de l\'última còpia desada; els comptes oberts en altres equips poden no estar al dia.',
      ],
    },
    {
      id: 'restaurante-cuenta-y-comandas',
      titulo: 'Comanda i compte de taula',
      resumen: 'Com prendre nota des de la carta tàctil, afegir apartats i notes per a cuina, enviar comandes i gestionar el bloqueig entre terminals.',
      rutas: ['/restaurante/mesa', '/restaurante/mesa/:mesa'],
      etiquetas: [
        'compte de taula',
        'comanda',
        'carta',
        'a cuina',
        'apartat',
        'nota',
        'missatge cuina',
        'alliberar taula',
        'anul·lar tot',
        'prendre el control',
      ],
      pasos: [
        {
          titulo: 'Afegir productes des de la carta o el cercador',
          detalle:
            'Fes servir la pestanya «Carta» (o el panell esquerre en pantalles grans) per prémer articles de la botonera tàctil i navegar entre nivells amb «← Enrere». També pots ajustar «Qtat.», escriure un «Codi, EAN o nom» i prémer «Afegir», o obrir el cercador amb «Cercar».',
        },
        {
          titulo: 'Separar per apartats i assignar comensal',
          detalle:
            'Prem «Apartat» per inserir separadors al tiquet (com ENTRANTS, PRIMERS o POSTRES). Si la botiga té activa la comanda per comensal, toca una cadira de la taula o els botons «C1», «C2»… abans de prémer els productes per assignar-los a aquella persona.',
        },
        {
          titulo: 'Editar línies i afegir notes per a cuina',
          detalle:
            'A la llista del «Compte» pots sumar o restar unitats amb «+» i «−» o treure una línia amb «×». Prem una línia per obrir la seva barra d\'edició amb «Preu», «Descompte», «Comensal C…» i «Nota» (per afegir indicacions com «sense ceba» o «poc fet» abans d\'enviar-la a cuina).',
        },
        {
          titulo: 'Enviar la comanda o un missatge a cuina',
          detalle:
            'Prem «A cuina» per enviar les línies pendents a les impressores i pantalles de cuina configurades; les línies enviades queden marcades amb «✓ Ja a cuina». Si necessites enviar un avís general de la taula (per exemple, «marxin segons»), prem «Missatge».',
        },
        {
          titulo: 'Desar i tornar, alliberar taula o anul·lar tot',
          detalle:
            'Prem «Desar» o «← Mapa» per desar els canvis i tornar al plànol. Si la taula es va obrir per error sense consum, fes servir «Alliberar taula». Per buidar tot el compte prem «Anul·lar tot» i confirma amb «Sí, anul·lar tot»; si ja hi havia plats a cuina, s\'enviarà també l\'anul·lació.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Prendre una comanda amb entrants i nota en un plat',
          escenario: 'La taula 3 demana dos entrants per compartir i un entrecot poc fet.',
          resultado: 'Prem «Apartat» i tria ENTRANTS, afegeix els entrants, toca la línia de l\'entrecot, prem «Nota» i selecciona «poc fet». En prémer «A cuina», la comanda arriba ordenada per apartats i amb la nota sota el plat.',
        },
      ],
      consejos: [
        'Un cop una línia té la marca «✓ Ja a cuina», el botó «Nota» es deshabilita; per avisar d\'un canvi posterior a cuina fes servir el botó «Missatge».',
        'Si un altre terminal té oberta la mateixa taula apareixerà l\'avís «Compte en ús». Fes servir «Prendre el control» només si l\'altre lloc s\'ha quedat penjat, ja que perdrà els canvis no desats.',
      ],
    },
    {
      id: 'restaurante-dividir-y-cobrar',
      titulo: 'Dividir compte i cobrament per comensal',
      resumen: 'Com repartir productes entre comensals, cobrar comptes parcials o complets i emetre el tiquet o factura.',
      rutas: ['/restaurante/mesa', '/restaurante/mesa/:mesa'],
      etiquetas: [
        'dividir compte',
        'cobrar',
        'comensal',
        'cobrament parcial',
        'client',
        'tiquet',
        'factura',
        'imprimir',
        'correu',
      ],
      pasos: [
        {
          titulo: 'Associar client si es necessita factura',
          detalle:
            'A la part superior del compte, prem «Client» (o «Canviar» si ja n\'hi ha un) per cercar un client existent, o prem «Nou» per donar-lo d\'alta sense sortir de la taula. Si no selecciones client, s\'emetrà un tiquet anònim.',
        },
        {
          titulo: 'Activar el mode Dividir compte',
          detalle:
            'Prem «Dividir compte» al peu del compte per obrir el panell de repartiment per comensal (C1, C2…). Per tornar a la vista normal sense cobrar, prem «Sortir de dividir» o «Amagar divisió».',
        },
        {
          titulo: 'Assignar productes i repartir unitats',
          detalle:
            'Marca les línies que corresponguin a una persona i prem «Assignar a C1», «Assignar a C2»… Si alguna línia marcada té més d\'una unitat, el sistema et preguntarà quantes unitats van a aquell comensal i deixarà la resta a la línia original.',
        },
        {
          titulo: 'Cobrar per comensal o cobrar la taula completa',
          detalle:
            'En el mode divisió, prem «Cobrar C1», «Cobrar C2»… per cobrar cada part amb el seu propi tiquet o factura. Per cobrar tot el compte d\'una sola vegada, prem «Cobrar» al peu de la pantalla.',
        },
        {
          titulo: 'Imprimir, enviar per correu i continuar',
          detalle:
            'Després de confirmar el cobrament veuràs els botons «Imprimir» i «Enviar per email». Si ha estat un cobrament parcial d\'un comensal, prem «Seguir amb el compte» per continuar amb la resta de la taula; si el compte queda tancat, prem «Tornar al mapa».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Repartir una ampolla compartida i cobrar a un comensal que marxa abans',
          escenario: 'En una taula de 3 persones hi ha 3 cafès en una mateixa línia i el comensal C1 vol pagar només el seu cafè i el seu plat.',
          resultado: 'Prem «Dividir compte», marca el plat i la línia de 3 cafès, prem «Assignar a C1» i indica 1 unitat de cafè. Després prem «Cobrar C1», lliura el seu tiquet i prem «Seguir amb el compte» per mantenir oberta la taula amb C2 i C3.',
        },
      ],
      consejos: [
        'Comprova el resum de cada comensal (import i nombre de productes) abans de prémer «Cobrar C…» per verificar que no queda cap producte sense assignar.',
      ],
    },
    {
      id: 'restaurante-configuracion',
      titulo: 'Configuració de sales, taules, cuines i impressores',
      resumen: 'Com dissenyar el plànol de sales i taules, donar d\'alta cuines, assignar articles a cada cuina i configurar impressores i textos ràpids.',
      rutas: ['/restaurante/configuracion'],
      etiquetas: [
        'sales i taules',
        'configuracio restaurant',
        'planol',
        'adorns',
        'cuines',
        'articles per cuina',
        'impressores de cuina',
        'apartats',
        'missatges',
        'notes rapides',
      ],
      pasos: [
        {
          titulo: 'Crear i gestionar sales',
          detalle:
            'A la secció «Sales» escriu el nom de la nova sala, tria la seva «Tarifa» (de l\'1 al 9) i prem «Afegir sala». Pots canviar el nom d\'una sala, modificar la seva tarifa o prémer «Eliminar» a qualsevol sala existent.',
        },
        {
          titulo: 'Dissenyar el plànol de taules i adorns',
          detalle:
            'Selecciona una sala per veure el seu plànol. Prem «Nova taula» (o «Editar» a la taula) per definir número, nom, seients i forma (Quadrada, Rodona o Rectangular) i prem «Desar taula». Arrossega les taules per col·locar-les a la graella de 10, arrossega la cantonada per redimensionar-les o fes servir «Girar 90°». També pots afegir adorns (planta, mur, barra, porta, finestra, columna), girar-los amb «Girar» o treure\'ls amb «Treure adorn».',
        },
        {
          titulo: 'Configurar cuines i accessos a pantalles',
          detalle:
            'A «Cuines» prem «Nova cuina» (o «Editar») per indicar «Descripció», «Impressora», «Impressora 2 (opcional)», «Línies de salt» i «Tall de paper per plat», i prem «Desar cuina». Just a sota, a «Pantalles de cuina», tens els enllaços directes per obrir cada monitor de cuina.',
        },
        {
          titulo: 'Assignar articles a cada cuina',
          detalle:
            'A «Articles per cuina» cerca per codi o descripció i filtra per família, subfamília o cuina. Tria la «Cuina» principal i, si escau, la «Cuina 2» de cada article i prem «Desar». Els articles sense cuina no s\'envien a comandes.',
        },
        {
          titulo: 'Definir impressores del lloc i textos ràpids',
          detalle:
            'A «Impressores de cuina d\'aquest lloc» indica quina impressora tèrmica fa servir aquest equip per a cada cuina (si es deixa buida, es fa servir la impressora general de la cuina) i prem «Desar». Al final de la pàgina pots afegir o eliminar «Apartats del tiquet», «Missatges de taula per a cuina» i «Notes ràpides per a productes».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Separar begudes per a barra i plats calents per a cuina',
          escenario: 'El local té una impressora a barra i una altra a cuina i vol que cada comanda surti a la seva zona.',
          resultado: 'Crea les cuines Barra i Cuina a la secció «Cuines», assigna cada beguda a Barra i cada plat a Cuina a «Articles per cuina» i configura les impressores a «Impressores de cuina d\'aquest lloc».',
        },
      ],
      consejos: [
        'Les cuines són comunes a totes les botigues, mentre que les sales, taules i impressores del lloc s\'ajusten a la botiga i a l\'equip actius.',
        'Les taules no es poden solapar entre si al plànol, però els adorns sí que es poden col·locar al costat.',
        'Si «Articles per cuina» supera els 1000 resultats, fes servir el cercador o els filtres de columna per localitzar els productes abans de desar.',
      ],
    },
    {
      id: 'restaurante-pantalla-cocina',
      titulo: 'Pantalles de cuina i flux de preparació',
      resumen: 'Com consultar les comandes obertes al monitor de cuina o barra i avançar el seu estat fins que se serveixen.',
      rutas: ['/restaurante/cocina', '/restaurante/cocina/:cocina'],
      etiquetas: [
        'pantalla de cuina',
        'cuina',
        'barra',
        'kds',
        'comandes',
        'pendent',
        'preparant',
        'llest',
        'servit',
        'anul·lacio',
      ],
      pasos: [
        {
          titulo: 'Obrir la pantalla de la cuina corresponent',
          detalle:
            'Des de Restaurant → Sales i taules, ves al bloc «Pantalles de cuina» i prem el botó de la cuina o barra que vulguis mostrar en aquell monitor.',
        },
        {
          titulo: 'Llegir les targetes de comanda',
          detalle:
            'Cada targeta mostra la taula d\'origen (o «Sense taula»), l\'hora, el número de compte, el lloc i l\'estat actual. A les línies veuràs el comensal («C1», «C2»…), la quantitat, el producte, els apartats i les notes marcades amb «»».',
        },
        {
          titulo: 'Identificar anul·lacions i missatges de sala',
          detalle:
            'Les comandes anul·lades destaquen amb l\'avís «ANUL·LAR · no preparar aquestes unitats». Els missatges generals enviats des de sala apareixen amb el prefix «MISSATGE:».',
        },
        {
          titulo: 'Avançar l\'estat de preparació',
          detalle:
            'Prem el botó principal de cada targeta per avançar el seu flux: de «Pendent» prem «Començar» (passa a «Preparant»), després prem «Llest» i, quan surti a sala, prem «Servit» per retirar-la de les comandes obertes.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Completar una comanda a cuina',
          escenario: 'Entra una comanda de la Taula 4 amb dos plats i la nota «sense ceba».',
          resultado: 'En començar a cuinar-la el cuiner prem «Començar» (estat «Preparant»); en emplatar prem «Llest» i quan el cambrer la recull prem «Servit», desapareixent de la pantalla.',
        },
      ],
      consejos: [
        'La pantalla de cuina s\'actualitza automàticament cada 5 segons i mostra l\'hora de l\'última actualització a la capçalera.',
        'Pots tornar a la configuració del mòdul en qualsevol moment prement «Configuració» a la cantonada superior dreta.',
      ],
    },
  ],
}
