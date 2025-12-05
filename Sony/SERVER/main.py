from PIL import Image, ImageDraw

# Create a simple image
img = Image.new("RGB", (800, 600), "white")
draw = ImageDraw.Draw(img)

# Component positions
arduino_pos = (300, 200)
pir_pos = (100, 100)
relay_pos = (500, 100)
siren_pos = (600, 300)
power_pos = (500, 400)

# Draw labeled boxes
components = {
    "Arduino UNO": arduino_pos,
    "PIR Sensor": pir_pos,
    "Relay Module": relay_pos,
    "Siren / Buzzer": siren_pos,
    "12V Power": power_pos,
}

for label, pos in components.items():
    draw.rectangle([pos, (pos[0]+120, pos[1]+60)], outline="black", width=2)
    draw.text((pos[0]+10, pos[1]+20), label, fill="black")

# Draw connection lines
connections = [
    (pir_pos[0]+120, pir_pos[1]+30, arduino_pos[0], arduino_pos[1]+10),
    (arduino_pos[0]+120, arduino_pos[1]+30, relay_pos[0], relay_pos[1]+30),
    (relay_pos[0]+60, relay_pos[1]+60, siren_pos[0], siren_pos[1]),
    (siren_pos[0], siren_pos[1]+60, power_pos[0]+60, power_pos[1]),
    (relay_pos[0]+60, relay_pos[1]+60, power_pos[0]+60, power_pos[1]),
]

for x1, y1, x2, y2 in connections:
    draw.line([(x1, y1), (x2, y2)], fill="red", width=2)

# Save or display the image
img.show()