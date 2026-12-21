USE borneo_basket;

INSERT INTO categories (category_id,name) VALUES
(1,'Handicrafts'),
(2,'Traditional Attire & Accessories'),
(3,'Keringkam Embroidery'),
(4,'Woven & Woodwork');

INSERT INTO products (product_id,category_id,name,description,price,stock,image_filename,ethnic_group,cultural_note) VALUES
(1,1,'Bamboo Cup Set','Bamboo Cup Set from Sarawak.',28,20,'','Bidayuh','Bamboo is a versatile everyday material in Bidayuh communities of southwest Sarawak, traditionally used for containers, utensils and building. These cups reflect that practical bamboo-working tradition.'),
(2,1,'Beaded Keychain','Beaded Keychain from Sarawak.',15,40,'','Orang Ulu','Beadwork is one of the best-known crafts of the Orang Ulu peoples of the Sarawak interior, where colourful beads decorate clothing, headwear and baby carriers. This keychain is a small, modern take on that tradition.'),
(3,1,'Sape Miniature','Sape Miniature from Sarawak.',90,6,'','Orang Ulu','The sape is a plucked, boat-shaped lute associated with Orang Ulu communities such as the Kenyah and Kayan, and is often played to accompany dances and ceremonies. This miniature is a decorative keepsake rather than a playable instrument.'),
(4,1,'Terendak Mini Hat','Terendak Mini Hat from Sarawak.',35,10,'','Melanau','The terendak is a wide woven hat associated with the Melanau of coastal Sarawak, often made from palm leaves and decorated with colourful patterns. This mini version is a decorative piece.'),
(5,1,'Pua Kumbu Runner','Pua Kumbu Runner from Sarawak.',180,3,'','Iban','Pua kumbu is the Iban ceremonial cloth, traditionally woven by women using the ikat technique. Its patterns carry meaning and the cloth has long been used in rituals and important occasions. This runner brings that textile art into the home.'),
(6,2,'Beaded Necklace','Beaded Necklace from Sarawak.',45,12,'','Orang Ulu','Beaded necklaces are part of traditional Orang Ulu adornment, where the colours and patterns of the beads can carry meaning. Each piece reflects a craft passed down through generations.'),
(7,2,'Beaded Headband','Beaded Headband from Sarawak.',40,15,'','Orang Ulu','Beaded headwear is worn by Orang Ulu communities during festivals and dances. Designs often draw on motifs from nature, such as plants, animals and flowing patterns.'),
(8,2,'Pua Kumbu Scarf','Pua Kumbu Scarf from Sarawak.',95,7,'','Iban','Made in the spirit of the Iban pua kumbu, a warp-ikat textile traditionally woven by women, this scarf carries a smaller piece of that textile heritage for everyday wear and gifting.'),
(9,2,'Songket Clutch','Songket Clutch from Sarawak.',85,11,'','Malay','Songket is a handwoven fabric with gold or silver threads, associated with Malay culture and worn at weddings and festive occasions. Sarawak Malay songket has its own distinctive character and motifs.'),
(10,2,'Terendak Sun Hat','Terendak Sun Hat from Sarawak.',60,9,'','Melanau','The Melanau terendak is a traditional woven hat made for protection from sun and rain, often decorated with colourful patterns. This sun hat continues that practical craft.'),
(11,3,'Keringkam Shawl','Keringkam Shawl from Sarawak.',350,2,'','Malay','Keringkam is a fine hand-embroidered shawl tradition of Sarawak Malay communities, often worn at weddings and festive occasions such as Hari Raya. Its delicate embroidery takes great skill and patience.'),
(12,3,'Keringkam Mini Shawl','Keringkam Mini Shawl from Sarawak.',220,4,'','Malay','A smaller version of the traditional Sarawak Malay keringkam, keeping the delicate hand embroidery of the full shawl. Suited as a gift or keepsake.'),
(13,3,'Keringkam Table Runner','Keringkam Table Runner from Sarawak.',190,3,'','Malay','This runner uses keringkam embroidery, a Sarawak Malay needlework tradition, on a household piece so the craft can be displayed at home during festive gatherings.'),
(14,3,'Keringkam Pouch','Keringkam Pouch from Sarawak.',55,14,'','Malay','A small pouch decorated with keringkam-style embroidery, a Sarawak Malay heritage craft. It is a practical way to carry or gift a piece of this tradition.'),
(15,3,'Keringkam Framed Motif','Keringkam Framed Motif from Sarawak.',120,0,'','Malay','A framed sample of keringkam embroidery motifs, presenting the fine detail of this Sarawak Malay craft as wall art.'),
(16,4,'Bemban Mat','Bemban Mat from Sarawak.',120,4,'','Iban','Mats woven from bemban reed are part of traditional longhouse life in several Dayak communities, including the Iban, where they are used for sitting, sleeping and gatherings. Fine mats are valued for their weaving and patterns.'),
(17,4,'Rattan Backpack','Rattan Backpack from Sarawak.',150,6,'','Iban','Woven rattan backpacks, often called ajat, are traditionally used by the Iban to carry belongings, for example to the farm or into the forest. This backpack follows that rattan-weaving tradition.'),
(18,4,'Tambok Basket','Tambok Basket from Sarawak.',75,8,'','Bidayuh','A woven basket inspired by traditional Bidayuh basketry, where rattan and bamboo are woven into containers for carrying and storing everyday goods.'),
(19,4,'Hornbill Carving','Hornbill Carving from Sarawak.',210,2,'','Orang Ulu','The hornbill is a symbol of Sarawak, known as the Land of the Hornbills, and holds spiritual meaning for many Dayak communities. Orang Ulu woodcarvers are known for detailed carving with bold, curling motifs.'),
(20,4,'Sago Serving Tray','Sago Serving Tray from Sarawak.',65,8,'','Melanau','Sago is closely tied to Melanau culture and food, with the sago palm a long-standing resource for the community. This serving tray draws on that connection for table use.');

INSERT INTO tags (tag_id,name) VALUES
(1,'Handmade'),
(2,'Gift'),
(3,'Gawai'),
(4,'Hari Raya');

INSERT INTO product_tags SELECT product_id,1 FROM products;
INSERT INTO product_tags SELECT product_id,2 FROM products WHERE price<=60;
INSERT INTO product_tags SELECT product_id,3 FROM products WHERE ethnic_group IN ('Iban','Bidayuh','Orang Ulu');
INSERT INTO product_tags SELECT product_id,4 FROM products WHERE ethnic_group IN ('Malay','Melanau');