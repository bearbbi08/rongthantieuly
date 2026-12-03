package com.beemobi.rongthanonline.gift;

import com.beemobi.rongthanonline.data.GiftCodeData;
import com.beemobi.rongthanonline.repository.GameRepository;
import com.beemobi.rongthanonline.server.Server;

import java.util.HashMap;

public class GiftCodeManager {
    private static final GiftCodeManager instance = new GiftCodeManager();

    public volatile HashMap<String, GiftCode> codes = new HashMap<>();

    public static GiftCodeManager getInstance() {
        return instance;
    }

    public synchronized void init() {
        HashMap<String, GiftCode> updated = new HashMap<>();
        for (GiftCodeData data : GameRepository.getInstance().giftCodeData.findAll()) {
            if (data.server == Server.ID || data.server == -1) {
                updated.put(data.code, new GiftCode(data));
            }
        }
        codes = updated;
    }
}
