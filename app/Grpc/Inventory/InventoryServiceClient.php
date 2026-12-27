<?php
// GENERATED CODE -- DO NOT EDIT!

namespace Inventory;

/**
 * خدمات المستودع المطلوبة
 */
class InventoryServiceClient extends \Grpc\BaseStub {

    /**
     * @param string $hostname hostname
     * @param array $opts channel options
     * @param \Grpc\Channel $channel (optional) re-use channel object
     */
    public function __construct($hostname, $opts, $channel = null) {
        parent::__construct($hostname, $opts, $channel);
    }

    /**
     * @param \Inventory\StockRequest $argument input argument
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\UnaryCall
     */
    public function GetStock(\Inventory\StockRequest $argument,
      $metadata = [], $options = []) {
        return $this->_simpleRequest('/inventory.InventoryService/GetStock',
        $argument,
        ['\Inventory\StockResponse', 'decode'],
        $metadata, $options);
    }

    /**
     * @param \Inventory\ReserveRequest $argument input argument
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\UnaryCall
     */
    public function ReserveStock(\Inventory\ReserveRequest $argument,
      $metadata = [], $options = []) {
        return $this->_simpleRequest('/inventory.InventoryService/ReserveStock',
        $argument,
        ['\Inventory\ReserveResponse', 'decode'],
        $metadata, $options);
    }

    /**
     * @param \Inventory\RollbackRequest $argument input argument
     * @param array $metadata metadata
     * @param array $options call options
     * @return \Grpc\UnaryCall
     */
    public function RollbackStock(\Inventory\RollbackRequest $argument,
      $metadata = [], $options = []) {
        return $this->_simpleRequest('/inventory.InventoryService/RollbackStock',
        $argument,
        ['\Inventory\RollbackResponse', 'decode'],
        $metadata, $options);
    }

}
