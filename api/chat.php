<?php
header("Content-Type: application/json");

$data = json_decode(file_get_contents("php://input"), true);
$msg = strtolower($data["message"] ?? "");

$knowledge = [
    [
        "keywords" => ["gay", "tonto", "gilipollas", "puta", "sexo", "autista", "maricón", "transexual", "anormal", "subnormal", "especialito", "inútil", "inutil", "soplapollas", "polla", "pene", "coño", "culo"],
        "response" => "En FunGameMC <b>NO permitimos el uso de insultos, palabras malsonantes y oscenas</b>, así que, ¡no digas eso!"
    ],
    [
        "keywords" => ["tlauncher", "minecraft premium", "cómo instalar minecraft"],
        "response" => 'Desde FunGameMC te recomendamos instalarte <a href="https://tlauncher.org">TLauncher</a> como opción de Minecraft Java gratis sin virus, si no compra el minecraft premium que te vendrá con el bedrock.'
    ],
    [
        "keywords" => ["entrar", "no puedo entrar", "login", "ip", "servidor", "version", "tipo de minecraft"],
        "response" => "El servidor es <b>Minecraft Java 1.21.10</b> La IP es <b>play.fungamemc.net</b> Al entrar al servidor, recuerda usar /login [contraseña] o si eres nuevo /register [contraseña] [contraseña]"
    ],
    [
        "keywords" => ["tienda", "rango", "comprar", "paypal", "pago", "tarjeta", "bizum"],
        "response" => 'En FunGameMC aceptamos los pagos por medio de <b>PayPal</b> en nuestra <a href="https://fungamemc.net/tienda.php">tienda online</a>.'
    ],
    [
        "keywords" => ["discord", "soporte", "ayuda"],
        "response" => 'Únete a nuestro <a href="https://discord.gg/DvBBepy2hR">Discord</a> para poder recibir un soporte directo con el STAFF de FunGameMC de forma rápida.'
    ],
    [
        "keywords" => ["horario", "cuando abre", "abierto"],
        "response" => "El servidor de Minecraft es <b>24/7</b> eso significa que está siempre encendido, por lo que, ¡ya te puedes unir!"
    ],
    [
        "keywords" => ["ban", "baneado", "desbanear", "sanción", "sancion", "sancionado", "injustamente"],
        "response" => 'Abre un ticket en <a href="https://discord.gg/DvBBepy2hR">Discord</a> para solicitar una revisión de su sanción y buscar una solución con el STAFF en el apartado de apelaciones.'
    ],
    [
        "keywords" => ["nuevo"],
        "response" => 'Únete a nuestro <a href="https://discord.gg/DvBBepy2hR">Discord</a>, mira la <a href="/wiki.php">Wiki</a> y entra con la ip: <b>play.fungamemc.net</b>'
    ],
    [
        "keywords" => ["arroyo"],
        "response" => 'Bofff ese chico si que está bueno. 🥵🥵🥵'
    ]
];

foreach ($knowledge as $item) {
    foreach ($item["keywords"] as $key) {
        if (strpos($msg, $key) !== false) {
            echo json_encode(["reply" => $item["response"]]);
            exit;
        }
    }
}

echo json_encode([
    "reply" => 'No tengo información sobre eso 😅. Abre un ticket en <a href="https://discord.gg/DvBBepy2hR" target="_blank">Discord</a> para ayudarte mejor.'
]);