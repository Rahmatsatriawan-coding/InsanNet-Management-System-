ALTER TABLE tagihan
    ADD CONSTRAINT uq_tagihan_pelanggan_periode UNIQUE (id_pelanggan, periode);
