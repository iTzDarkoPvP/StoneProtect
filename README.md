# 🛡️ StoneProtect

Un sistema avanzado de protección de tierras para **PocketMine-MP (API 1.0.0 - 2.0.0)** basado en el uso de "piedras" personalizables. Permite a los jugadores comprar, colocar y gestionar zonas protegidas contra rotura, construcción y PvP, ideal para servidores Survival, Factions o SkyBlock con economía integrada.

---

### ⚡ Función
*   **Protección por Piedras:** Los jugadores compran ítems especiales ("piedras") que, al colocarse, crean una zona protegida de rango configurable (ej. 16x16, 24x24).
*   **Gestión Completa:**
    *   **Dueños y Ayudantes:** El creador puede agregar amigos para construir/destruir en su zona.
    *   **Transferencia:** Posibilidad de ceder la propiedad de una protección a otro jugador.
    *   **Homes Internos:** Sistema de teletransporte (`/st home`) limitado exclusivamente dentro de las protecciones propias.
*   **Seguridad Total:** Bloquea automáticamente la rotura, colocación, interacción con cofres y daño PvP (configurable) dentro de las zonas protegidas.
*   **Visualización de Límites:** Comando `/st ver on` que muestra partículas en el suelo para delimitar visualmente el área protegida.
*   **Economía Integrada:** Conecta nativamente con **EconomyAPI** para cobrar las piedras al comprarlas.

---

### ⚙️ Configuración Rápida
El plugin utiliza 3 archivos principales para su gestión:
*   **`config.yml`:** Ajusta el máximo de protecciones por usuario, mundos permitidos, tipo de partículas y activación de PvP en zonas.
*   **`piedras.yml`:** Define los tipos de piedras disponibles (ID, precio, rango y nombre personalizado).
*   **`mensajes.yml`:** Controla absolutamente todos los textos del plugin (comandos, errores, notificaciones de entrada/salida) con soporte de colores y variables.

> **Comandos Principales:**
> *   Admin: `/stone` (o `/sn`) para crear/editar piedras.
> *   Usuario: `/stoneprotect` (o `/st`) para comprar, proteger y gestionar homes.

> **Autor:** iTzDarkoPvP  
> **Versión:** 1.0.0  
> **Requisito:** EconomyAPI (recomendado). ¡Solo instala y reinicia!
