<?php
namespace App\Services;

/**
 * Barcode Generator Utility
 * Generates EAN-13, EAN-8, and Code128 barcode images
 * Uses GD library for image generation
 */
class BarcodeGenerator {

    private $scale;
    private $height;

    public function __construct($scale = 2, $height = 60) {
        $this->scale = $scale;
        $this->height = $height;
    }

    /**
     * Generate a barcode image
     */
    public function generate($code, $format = 'EAN-13', $outputFile = null) {
        switch ($format) {
            case 'EAN-13':
                $binary = $this->encodeEAN13($code);
                break;
            case 'EAN-8':
                $binary = $this->encodeEAN8($code);
                break;
            case 'CODE128':
                $binary = $this->encodeCode128($code);
                break;
            default:
                throw new \Exception("Unsupported barcode format: $format");
        }

        $image = $this->createBarcodeImage($binary, $code);
        
        if ($outputFile) {
            imagepng($image, $outputFile);
            imagedestroy($image);
            return $outputFile;
        }

        // Output directly
        header('Content-Type: image/png');
        imagepng($image);
        imagedestroy($image);
        return true;
    }

    /**
     * Create GD image from binary barcode representation
     */
    private function createBarcodeImage($binary, $code) {
        $width = strlen($binary) * $this->scale;
        $height = $this->height + 20; // Extra space for text
        
        $image = imagecreate($width, $height);
        
        // Colors
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        
        imagefill($image, 0, 0, $white);
        
        // Draw bars
        for ($i = 0; $i < strlen($binary); $i++) {
            if ($binary[$i] === '1') {
                imagefilledrectangle(
                    $image,
                    $i * $this->scale, 0,
                    ($i + 1) * $this->scale - 1, $this->height,
                    $black
                );
            }
        }
        
        // Draw text
        $textColor = imagecolorallocate($image, 0, 0, 0);
        $fontSize = 3;
        $textWidth = imagefontwidth($fontSize) * strlen($code);
        $x = ($width - $textWidth) / 2;
        imagestring($image, $fontSize, $x, $this->height + 2, $code, $textColor);
        
        return $image;
    }

    /**
     * Encode EAN-13 barcode
     */
    private function encodeEAN13($code) {
        $code = str_replace('-', '', $code);
        $code = str_replace(' ', '', $code);
        
        if (strlen($code) < 12) {
            $code = str_pad($code, 12, '0', STR_PAD_LEFT);
        }
        
        if (strlen($code) > 13) {
            $code = substr($code, 0, 13);
        }
        
        // Calculate check digit if needed
        if (strlen($code) === 12) {
            $sum = 0;
            for ($i = 0; $i < 12; $i++) {
                $sum += ($i % 2 === 0) ? (int)$code[$i] : (int)$code[$i] * 3;
            }
            $checkDigit = (10 - ($sum % 10)) % 10;
            $code .= $checkDigit;
        }
        
        // EAN-13 encoding tables
        $L = [
            '0001101', '0011001', '0010011', '0111101', '0100011',
            '0110001', '0101111', '0111011', '0110111', '0001011'
        ];
        $R = [
            '1110010', '1100110', '1101100', '1000010', '1011100',
            '1001110', '1010000', '1000100', '1001000', '1110100'
        ];
        $G = [
            '0100111', '0110011', '0011011', '0100001', '0011101',
            '0111001', '0000101', '0010001', '0001001', '0010111'
        ];
        
        $patterns = [
            'LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG',
            'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'
        ];
        
        $firstDigit = (int)$code[0];
        $pattern = $patterns[$firstDigit];
        
        $result = '101'; // Start
        for ($i = 1; $i <= 6; $i++) {
            $digit = (int)$code[$i];
            if ($pattern[$i - 1] === 'L') {
                $result .= $L[$digit];
            } else {
                $result .= $G[$digit];
            }
        }
        $result .= '01010'; // Middle
        for ($i = 7; $i <= 12; $i++) {
            $result .= $R[(int)$code[$i]];
        }
        $result .= '101'; // End
        
        return $result;
    }

    /**
     * Encode EAN-8 barcode
     */
    private function encodeEAN8($code) {
        $code = str_replace('-', '', $code);
        $code = str_replace(' ', '', $code);
        
        if (strlen($code) < 7) {
            $code = str_pad($code, 7, '0', STR_PAD_LEFT);
        }
        
        if (strlen($code) > 8) {
            $code = substr($code, 0, 8);
        }
        
        // Calculate check digit if needed
        if (strlen($code) === 7) {
            $sum = 0;
            for ($i = 0; $i < 7; $i++) {
                $sum += ($i % 2 === 0) ? (int)$code[$i] * 3 : (int)$code[$i];
            }
            $checkDigit = (10 - ($sum % 10)) % 10;
            $code .= $checkDigit;
        }
        
        $L = [
            '0001101', '0011001', '0010011', '0111101', '0100011',
            '0110001', '0101111', '0111011', '0110111', '0001011'
        ];
        $R = [
            '1110010', '1100110', '1101100', '1000010', '1011100',
            '1001110', '1010000', '1000100', '1001000', '1110100'
        ];
        
        $result = '101'; // Start
        for ($i = 0; $i < 4; $i++) {
            $result .= $L[(int)$code[$i]];
        }
        $result .= '01010'; // Middle
        for ($i = 4; $i < 8; $i++) {
            $result .= $R[(int)$code[$i]];
        }
        $result .= '101'; // End
        
        return $result;
    }

    /**
     * Encode Code128 barcode
     */
    private function encodeCode128($code) {
        // Code 128 B encoding table
        $patterns = [
            '11011001100', '11001101100', '11001100110', '10010011000', '10010001100',
            '10001001100', '10011001000', '10011000100', '10001100100', '11001001000',
            '11001000100', '11000100100', '10110011100', '10011011100', '10011001110',
            '10111001100', '10011101100', '10011100110', '11001110010', '11001011100',
            '11001001110', '11011100100', '11001110100', '11101101110', '11101001100',
            '11100101100', '11100100110', '11101100100', '11100110100', '11100110010',
            '11011011000', '11011000110', '11000110110', '10100011000', '10001011000',
            '10001000110', '10110001000', '10001101000', '10001100010', '11010001000',
            '11000101000', '11000100010', '10110111000', '10110001110', '10001101110',
            '10111011000', '10111000110', '10001110110', '11101110110', '11010001110',
            '11000101110', '11011101000', '11011100010', '11011101110', '11101011000',
            '11101000110', '11100010110', '11101101000', '11101100010', '11100011010',
            '11101111010', '11001000010', '11110001010', '10100110000', '10100001100',
            '10010110000', '10010000110', '10000101100', '10000100110', '10110010000',
            '10110000100', '10011010000', '10011000010', '10000110100', '10000110010',
            '11000010010', '11001010000', '11110111010', '11000010100', '10001111010',
            '10100111100', '10010111100', '10010011110', '10111100100', '10011110100',
            '10011110010', '11110100100', '11110010100', '11110010010', '11011011110',
            '11011110110', '11110110110', '10101111000', '10100011110', '10001011110',
            '10111101000', '10111100010', '11110101000', '11110100010', '10111011110',
            '10111101110', '11101011110', '11110101110', '11010000100', '11010010000',
            '11010011100', '1100011101011'
        ];
        
        $startB = 104;
        $stop = 106;
        
        $result = $patterns[$startB]; // Start Code B
        $checksum = $startB;
        
        $codeArray = str_split($code);
        $count = count($codeArray);
        
        foreach ($codeArray as $i => $char) {
            $val = ord($char) - 32;
            if ($val < 0 || $val > 99) {
                $val = 0; // Replace invalid chars with space
            }
            $result .= $patterns[$val];
            $checksum += $val * ($i + 1);
        }
        
        $checksum %= 103;
        $result .= $patterns[$checksum];
        $result .= $patterns[$stop]; // Stop
        $result .= '11'; // Terminate
        
        return $result;
    }

    /**
     * Validate EAN-13 check digit
     */
    public function validateEAN13($code) {
        $code = preg_replace('/[^0-9]/', '', $code);
        if (strlen($code) !== 13) return false;
        
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += ($i % 2 === 0) ? (int)$code[$i] : (int)$code[$i] * 3;
        }
        $checkDigit = (10 - ($sum % 10)) % 10;
        return $checkDigit === (int)$code[12];
    }

    /**
     * Generate a batch of barcodes for labels
     */
    public function generateBatch($products, $outputDir) {
        $results = [];
        foreach ($products as $product) {
            $filename = $product['barcode'] . '.png';
            $path = $outputDir . '/' . $filename;
            $this->generate($product['barcode'], $product['barcode_format'] ?? 'EAN-13', $path);
            $results[] = [
                'product' => $product['name'],
                'barcode' => $product['barcode'],
                'image' => $path
            ];
        }
        return $results;
    }
}
