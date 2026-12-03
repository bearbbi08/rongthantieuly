package com.beemobi.rongthanonline.api;

import com.beemobi.rongthanonline.entity.player.PlayerManager;
import com.beemobi.rongthanonline.gift.GiftCodeManager;
import com.beemobi.rongthanonline.map.MapManager;
import com.beemobi.rongthanonline.map.Zone;
import com.beemobi.rongthanonline.network.SessionManager;
import com.beemobi.rongthanonline.server.Server;
import com.beemobi.rongthanonline.server.ServerMaintenance;
import com.google.gson.Gson;
import com.google.gson.JsonParseException;
import org.apache.log4j.Logger;
import org.springframework.core.env.Environment;
import org.springframework.http.ResponseEntity;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RestController;

import javax.servlet.http.HttpServletRequest;
import java.io.IOException;
import java.net.InetAddress;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.util.ArrayList;
import java.util.List;
import java.util.Map;

@RestController
public final class NroWebOpsController {
    private static final class Command {
        private String action;
        private String message;
        private Integer minutes;
        private Integer player_id;
    }

    private static final Logger logger = Logger.getLogger(NroWebOpsController.class);
    private final Gson gson = new Gson();
    private final byte[] expectedKey;
    private List<Map<String, Object>> bossSnapshot;
    private long bossSnapshotTime;

    public NroWebOpsController(Environment environment) {
        String key = environment.getProperty("nro.www.key", "");
        expectedKey = key.matches("[a-f0-9]{64}") ? key.getBytes(StandardCharsets.US_ASCII) : new byte[0];
    }

    @PostMapping(path = "/internal/nro-www", consumes = "application/json", produces = "application/json")
    public ResponseEntity<Map<String, Object>> execute(HttpServletRequest request) throws IOException {
        String key = request.getHeader("X-NRO-Ops-Key");
        if (expectedKey.length == 0 || !InetAddress.getByName(request.getRemoteAddr()).isLoopbackAddress() ||
                key == null || !key.matches("[a-f0-9]{64}") ||
                !MessageDigest.isEqual(expectedKey, key.getBytes(StandardCharsets.US_ASCII))) {
            return error(401);
        }

        byte[] requestBody = request.getInputStream().readNBytes(4097);
        if (requestBody.length > 4096) {
            return error(413);
        }
        Command command;
        try {
            command = gson.fromJson(new String(requestBody, StandardCharsets.UTF_8), Command.class);
        } catch (JsonParseException exception) {
            return error(400);
        }
        if (command == null || command.action == null) {
            return error(400);
        }
        return apply(command);
    }

    private synchronized ResponseEntity<Map<String, Object>> apply(Command command) {
        Server server = Server.getInstance();
        ServerMaintenance maintenance = ServerMaintenance.getInstance();
        if ("status".equals(command.action)) {
            Runtime jvm = Runtime.getRuntime();
            return ResponseEntity.ok(Map.of(
                    "ok", true,
                    "running", server.isRunning,
                    "maintenance", maintenance.isRunning,
                    "seconds", Math.max(0, maintenance.seconds),
                    "players", PlayerManager.getInstance().getCountPlayer(),
                    "sessions", SessionManager.getInstance().getCountSession(),
                    "heapMiB", (jvm.totalMemory() - jvm.freeMemory()) / (1024 * 1024)
            ));
        }
        if ("bosses".equals(command.action)) {
            return ResponseEntity.ok(Map.of("ok", true, "running", server.isRunning && !server.isMaintained,
                    "bosses", server.isRunning && !server.isMaintained ? visibleBosses() : List.of()));
        }
        if (!server.isRunning || server.service == null || maintenance.isRunning || server.isMaintained) {
            return error(409);
        }

        try {
            switch (command.action) {
                case "save" -> server.saveData();
                case "gift_reload" -> GiftCodeManager.getInstance().init();
                case "announce" -> server.service.serverChat(message(command, 480));
                case "kick" -> {
                    if (command.player_id == null || command.player_id < 1) {
                        return error(400);
                    }
                    var player = PlayerManager.getInstance().findPlayerById(command.player_id);
                    if (player == null || !player.isPlayer() || player.server != Server.ID || player.session == null) {
                        return error(409);
                    }
                    player.session.disconnect();
                }
                case "maintenance" -> {
                    Integer minutes = command.minutes;
                    if (minutes == null || minutes < 1 || minutes > 120) {
                        return error(400);
                    }
                    maintenance.start(message(command, 360), minutes * 60);
                }
                default -> { return error(400); }
            }
            return ResponseEntity.ok(Map.of("ok", true));
        } catch (IllegalArgumentException exception) {
            return error(400);
        } catch (RuntimeException exception) {
            logger.warn("NRO WWW command failed (" + exception.getClass().getSimpleName() + ")");
            return error(503);
        }
    }

    private List<Map<String, Object>> visibleBosses() {
        long now = System.nanoTime();
        if (bossSnapshot != null && now - bossSnapshotTime < 5_000_000_000L) {
            return bossSnapshot;
        }
        var maps = MapManager.getInstance().maps;
        if (maps == null) {
            return List.of();
        }
        List<Map<String, Object>> bosses = new ArrayList<>();
        for (var map : maps.values()) {
            if (map.expansion != null || map.template == null) {
                continue;
            }
            List<Zone> zones;
            map.lock.readLock().lock();
            try {
                zones = List.copyOf(map.zones);
            } finally {
                map.lock.readLock().unlock();
            }
            for (Zone zone : zones) {
                for (var boss : zone.getPlayers(Zone.TYPE_BOSS)) {
                    long hp = boss.hp;
                    if (hp > 0 && bosses.size() < 48) {
                        bosses.add(Map.of("name", boss.name, "hp", Long.toString(hp), "maxHp", Long.toString(boss.maxHp),
                                "map", map.template.name, "zone", zone.id));
                    }
                }
            }
            if (bosses.size() >= 48) {
                break;
            }
        }
        bossSnapshot = List.copyOf(bosses);
        bossSnapshotTime = now;
        return bossSnapshot;
    }

    private static String message(Command command, int limit) {
        String message = command.message;
        if (message == null || message.isBlank() || message.getBytes(StandardCharsets.UTF_8).length > limit) {
            throw new IllegalArgumentException("Invalid message");
        }
        return message.trim();
    }

    private static ResponseEntity<Map<String, Object>> error(int code) {
        return ResponseEntity.status(code).body(Map.of("ok", false));
    }
}
